<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Support\ChatCategory;
use App\Support\PeriodFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatDocumentationController extends Controller
{
    // ── 1. Daftar Percakapan (per kontak) ──────────────────────────────────────

    public function conversations(Request $request): JsonResponse
    {
        $user = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);

        $query = Chat::select([
            'id', 'contact_number', 'contact_name', 'message', 'direction',
            'status', 'is_auto_replied', 'sentiment', 'message_type',
            'timestamp', 'wilayah', 'ai_summary', 'screenshot_path',
        ])
            ->forUser($user)
            ->when($user->isProvinsi(), fn($q) => $q->where('wilayah', $user->wilayah))
            ->where('direction', 'inbound')
            ->when($request->filled('date'), fn($q) => $q->whereDate('timestamp', $request->date))
            ->when(!$request->filled('date'), fn($q) => PeriodFilter::apply($q, $year, $month))
            ->when($request->sentiment && $request->sentiment !== 'all', fn ($q) =>
                $q->where('sentiment', $request->sentiment)
            )
            ->when($request->category && $request->category !== 'all', function ($q) use ($request) {
                $cat = $request->category;
                $q->where(function ($inner) use ($cat) {
                    match ($cat) {
                        'Permintaan Data'      => $inner->where('message', 'like', '%data%')
                                                        ->orWhere('message', 'like', '%statistik%')
                                                        ->orWhere('message', 'like', '%penduduk%')
                                                        ->orWhere('message', 'like', '%panen%'),
                        'Konsultasi Statistik' => $inner->where('message', 'like', '%metodologi%')
                                                        ->orWhere('message', 'like', '%konsultasi%')
                                                        ->orWhere('message', 'like', '%inflasi%'),
                        'Perpustakaan Digital' => $inner->where('message', 'like', '%perpustakaan%')
                                                        ->orWhere('message', 'like', '%publikasi%'),
                        'Informasi Umum'       => $inner->where('message', 'like', '%jam%')
                                                        ->orWhere('message', 'like', '%buka%')
                                                        ->orWhere('message', 'like', '%layanan%'),
                        default => null,
                    };
                });
            })
            ->when($request->search, fn ($q) =>
                $q->where(fn ($inner) =>
                    $inner->where('message', 'like', "%{$request->search}%")
                          ->orWhere('contact_name', 'like', "%{$request->search}%")
                          ->orWhere('contact_number', 'like', "%{$request->search}%")
                )
            )
            ->orderByDesc('timestamp')
            ->limit(500);

        $grouped = $query->get()
            ->groupBy('contact_number')
            ->map(function ($messages) {
                $messages  = $messages->sortByDesc('timestamp');
                $latest    = $messages->first(); // Pesan terbaru
                $firstIn   = $messages->where('direction', 'inbound')->first(); // Inbound terbaru (bukan last!)
                $hasShot   = $messages->whereNotNull('screenshot_path')->isNotEmpty();

                return [
                    'id'               => $latest->id,
                    'contact_number'   => $latest->contact_number,
                    'contact_name'     => $latest->contact_name,
                    'preview'          => Str::limit($firstIn?->message ?? $latest->message, 140),
                    'timestamp'        => $latest->timestamp?->toIso8601String(),
                    'timestamp_label'  => $latest->timestamp?->translatedFormat('d M Y, H:i'),
                    'status'           => $latest->status,
                    'sentiment'        => $latest->sentiment,
                    'is_auto_replied'  => (bool) $latest->is_auto_replied,
                    'message_count'    => $messages->count(),
                    'category'         => ChatCategory::detect($firstIn?->message ?? $latest->message ?? ''),
                    'tags'             => ChatCategory::tagsForChat($latest),
                    'has_screenshot'   => $hasShot,
                    'screenshot_url'   => $hasShot
                        ? asset('storage/' . $messages->whereNotNull('screenshot_path')->sortByDesc('timestamp')->first()->screenshot_path)
                        : null,
                    'wilayah'          => $latest->wilayah,
                ];
            })
            ->values()
            ->sortByDesc('timestamp')
            ->values();

        $page    = max(1, (int) $request->input('page', 1));
        $perPage = 15;
        $total   = $grouped->count();
        $items   = $grouped->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'data'         => $items,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
            'total'        => $total,
            'ai_online'    => collect(app(\App\Services\AI\AIProviderManager::class)->getProviderStatus())
                ->contains(fn ($item) => ($item['status'] ?? null) === 'ok'),
        ]);
    }

    // ── 2. Thread Percakapan Satu Kontak ───────────────────────────────────────

    public function thread(Request $request, string $contactNumber): JsonResponse
    {
        $user    = Auth::user();
        $decoded = urldecode($contactNumber);

        $query = Chat::select([
                'id', 'wa_message_id', 'replied_to_id', 'contact_number', 'contact_name', 'message', 'direction',
                'status', 'is_auto_replied', 'sentiment', 'message_type',
                'media_path', 'transcription', 'ai_summary', 'timestamp', 'wilayah',
                'screenshot_path',
            ])
            ->with('repliedTo')
            ->where('contact_number', $decoded)
            ->orderBy('timestamp', 'asc');

        // Scope wilayah — filter by wilayah (bukan user_id) agar konsisten dengan conversations()
        $query->forUser($user)
              ->when($user->isProvinsi(), fn($q) => $q->where('wilayah', $user->wilayah));

        // Filter periode opsional
        if ($request->filled('date')) {
            $query->whereDate('timestamp', $request->date);
        } elseif ($request->filled('year')) {
            ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
            PeriodFilter::apply($query, $year, $month);
        }

        $allResults = $query->get();

        $messages = $allResults->map(function ($msg) {
            $quotedMsg = null;
            if ($msg->repliedTo) {
                $quotedMsg = [
                    'id'         => $msg->repliedTo->id,
                    'message'    => $msg->repliedTo->message,
                    'direction'  => $msg->repliedTo->direction,
                    'contact_name' => $msg->repliedTo->contact_name,
                ];
            }

            return [
                'id'             => $msg->id,
                'contact_number' => $msg->contact_number,
                'contact_name'   => $msg->contact_name,
                'message'        => $msg->message,
                'direction'      => $msg->direction,
                'status'         => $msg->status,
                'sentiment'      => $msg->sentiment,
                'is_auto_replied'=> (bool) $msg->is_auto_replied,
                'message_type'   => $msg->message_type,
                'transcription'  => $msg->transcription,
                'ai_summary'     => $msg->ai_summary,
                'timestamp'      => $msg->timestamp?->toIso8601String(),
                'timestamp_label'=> $msg->timestamp?->translatedFormat('d M Y, H:i'),
                'media_url'      => $msg->media_path ? asset('storage/' . $msg->media_path) : null,
                'screenshot_url' => $msg->screenshot_path ? asset('storage/' . $msg->screenshot_path) : null,
                'wilayah'        => $msg->wilayah,
                'quoted_message' => $quotedMsg,
            ];
        });

        $screenshots = $allResults->whereNotNull('screenshot_path')
            ->map(fn($m) => [
                'url'       => asset('storage/' . $m->screenshot_path),
                'timestamp' => $m->timestamp?->toIso8601String(),
                'label'     => $m->timestamp?->translatedFormat('d M Y, H:i'),
            ])
            ->values();

        $info = $messages->first();

        return response()->json([
            'contact_number' => $decoded,
            'contact_name'   => $info['contact_name'] ?? null,
            'wilayah'        => $info['wilayah'] ?? null,
            'total'          => $messages->count(),
            'messages'       => $messages->values(),
            'screenshots'    => $screenshots,
        ]);
    }

    // ── 3. Ekspor Percakapan sebagai Teks ──────────────────────────────────────

    public function exportText(Request $request, string $contactNumber): Response
    {
        $user    = Auth::user();
        $decoded = urldecode($contactNumber);

        $query = Chat::select([
                'contact_number', 'contact_name', 'message', 'direction',
                'status', 'is_auto_replied', 'message_type', 'transcription', 'timestamp', 'wilayah',
            ])
            ->where('contact_number', $decoded)
            ->orderBy('timestamp', 'asc');

        // Scope wilayah
        $query->forUser($user)
              ->when($user->isProvinsi(), fn($q) => $q->where('wilayah', $user->wilayah));

        if ($request->filled('date')) {
            $query->whereDate('timestamp', $request->date);
        } elseif ($request->filled('year')) {
            ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
            PeriodFilter::apply($query, $year, $month);
        }

        $messages = $query->get();

        if ($messages->isEmpty()) {
            abort(404, 'Tidak ada percakapan untuk nomor ini.');
        }

        $contactName = $messages->first()->contact_name ?? 'Tidak Diketahui';
        $wilayah     = $messages->first()->wilayah ?? '-';
        $exportDate  = now()->translatedFormat('d F Y, H:i') . ' WIB';
        $periodLabel = $request->filled('month')
            ? now()->setMonth((int) $request->month)->format('F') . ' ' . $request->input('year', now()->year)
            : 'Tahun ' . $request->input('year', now()->year);

        // ── Buat konten teks ──
        $lines   = [];
        $lines[] = '=' . str_repeat('=', 70);
        $lines[] = '  ARSIP PERCAKAPAN WHATSAPP — LAYANAN PST BPS BANGKA BELITUNG';
        $lines[] = '=' . str_repeat('=', 70);
        $lines[] = '';
        $lines[] = "Nomor Kontak : {$decoded}";
        $lines[] = "Nama Kontak  : {$contactName}";
        $lines[] = "Wilayah      : {$wilayah}";
        $lines[] = "Periode      : {$periodLabel}";
        $lines[] = "Total Pesan  : {$messages->count()} pesan";
        $lines[] = "Diekspor     : {$exportDate}";
        $lines[] = '';
        $lines[] = str_repeat('-', 72);
        $lines[] = '';

        foreach ($messages as $msg) {
            $ts      = $msg->timestamp?->translatedFormat('d M Y, H:i') ?? '—';
            $dir     = $msg->direction === 'inbound' ? 'MASYARAKAT' : 'PETUGAS PST';
            $auto    = $msg->is_auto_replied ? ' [AI]' : '';
            $content = $msg->message_type === 'audio'
                ? ($msg->transcription ? '[Pesan Suara] ' . $msg->transcription : '[Pesan Suara — tidak ada transkripsi]')
                : ($msg->message ?? '');

            $lines[] = "[{$ts}] {$dir}{$auto}";
            $lines[] = $content;
            $lines[] = '';
        }

        $lines[] = str_repeat('=', 72);
        $lines[] = '  Dokumen ini merupakan arsip resmi layanan PST BPS Babel.';
        $lines[] = str_repeat('=', 72);

        $content  = implode("\n", $lines);
        $filename = 'percakapan_' . preg_replace('/\D/', '', $decoded) . '_' . now()->format('Ymd_His') . '.txt';

        return response($content, 200, [
            'Content-Type'        => 'text/plain; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // ── 4. Ekspor Percakapan sebagai PDF ──────────────────────────────────────

    public function exportPdf(Request $request, string $contactNumber): Response
    {
        $user    = Auth::user();
        $decoded = urldecode($contactNumber);

        $query = Chat::select([
                'contact_number', 'contact_name', 'message', 'direction',
                'status', 'is_auto_replied', 'message_type', 'transcription', 'timestamp', 'wilayah',
            ])
            ->where('contact_number', $decoded)
            ->orderBy('timestamp', 'asc');

        $query->forUser($user)
              ->when($user->isProvinsi(), fn($q) => $q->where('wilayah', $user->wilayah));

        if ($request->filled('date')) {
            $query->whereDate('timestamp', $request->date);
        } elseif ($request->filled('year')) {
            ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
            PeriodFilter::apply($query, $year, $month);
        }

        $messages = $query->get();

        if ($messages->isEmpty()) {
            abort(404, 'Tidak ada percakapan untuk nomor ini.');
        }

        $contactName = $messages->first()->contact_name ?? 'Tidak Diketahui';
        $wilayah     = $messages->first()->wilayah ?? '-';
        $exportDate  = now()->translatedFormat('d F Y, H:i') . ' WIB';
        $periodLabel = $request->filled('month')
            ? now()->setMonth((int) $request->month)->format('F') . ' ' . $request->input('year', now()->year)
            : 'Tahun ' . $request->input('year', now()->year);

        $pdf = Pdf::loadView('chat.pdf', compact(
            'decoded', 'contactName', 'wilayah', 'periodLabel', 'exportDate', 'messages'
        ));
        $pdf->setPaper('a4', 'portrait');

        $filename = 'percakapan_' . preg_replace('/\D/', '', $decoded) . '_' . now()->format('Ymd_His') . '.pdf';
        return $pdf->download($filename);
    }

    // ── 5. Simpan Screenshot dari Client (base64 PNG) ──────────────────────────

    public function saveScreenshot(Request $request): JsonResponse
    {
        $request->validate([
            'contact_number' => ['required', 'string'],
            'image_base64'   => ['required', 'string'],
            'year'           => ['nullable', 'integer'],
            'month'          => ['nullable', 'integer'],
        ]);

        $user    = Auth::user();
        $decoded = $request->contact_number;

        // Cari chat terbaru kontak ini pada periode yang dipilih
        $latestChat = Chat::where('contact_number', $decoded)
            ->forUser($user)
            ->when($user->isProvinsi(), fn($q) => $q->where('wilayah', $user->wilayah))
            ->when($request->filled('year'), function($q) use ($request) {
                PeriodFilter::apply($q, $request->year, $request->month);
            })
            ->orderByDesc('timestamp')
            ->first();

        if (! $latestChat) {
            return response()->json(['error' => 'Percakapan tidak ditemukan'], 404);
        }

        // Decode base64
        $imageData = $request->image_base64;
        // Handle format: data:image/png;base64,<data>
        if (str_contains($imageData, ',')) {
            $imageData = explode(',', $imageData, 2)[1];
        }

        $binary = base64_decode($imageData);
        if (! $binary) {
            return response()->json(['error' => 'Data gambar tidak valid'], 422);
        }

        // Simpan ke storage
        $wilayahSlug = Str::slug($latestChat->wilayah ?? 'umum');
        $numberSlug  = preg_replace('/\D/', '', $decoded);
        
        // Nama file berdasarkan periode yang dipilih
        $periodStr = $request->filled('year') 
            ? $request->year . ($request->filled('month') ? sprintf('%02d', $request->month) : '')
            : now()->format('Ym');
            
        $filename = "screenshots/{$wilayahSlug}/{$numberSlug}_{$periodStr}_" . now()->format('His') . '.png';

        Storage::disk('public')->put($filename, $binary);

        // Update screenshot_path di record terbaru
        $latestChat->update(['screenshot_path' => $filename]);

        return response()->json([
            'success'        => true,
            'screenshot_url' => asset('storage/' . $filename),
            'filename'       => $filename,
        ]);
    }

    public function reply(Request $request): JsonResponse
    {
        return app(ChatController::class)->reply($request);
    }

    /**
     * Dapatkan saran jawaban AI untuk pesan teks (meniru logika TTS).
     */
    public function getAiSuggestion(string $id): JsonResponse
    {
        $user = Auth::user();
        $chat = Chat::findOrFail($id);

        if (!$user->isProvinsi() && $chat->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $resolver = app(\App\Services\WaAudioAnswerResolver::class);
        $wilayah = $chat->wilayah ?? $user->wilayah ?? 'BPS';
        
        // Gunakan resolver yang sama dengan fitur audio/TTS
        $resolved = $resolver->resolve(
            $user,
            $chat->message,
            $wilayah,
            null,
            $chat->message,
            $chat
        );

        // Jika tidak ada di knowledge base, coba ringkas atau tanya AI secara langsung
        $suggestion = $resolved['answer'];
        
        if (!$suggestion) {
            $aiManager = app(\App\Services\AI\AIProviderManager::class);
            try {
                $suggestion = $aiManager->generateForUseCase(
                    'chat',
                    "Seorang pelanggan bertanya: \"{$chat->message}\"\n\nBerikan draf jawaban yang sopan, profesional, dan membantu dalam bahasa Indonesia.",
                    ['max_tokens' => 500]
                );
            } catch (\Throwable $e) {
                $suggestion = null;
            }
        }

        return response()->json([
            'success' => true,
            'suggestion' => $suggestion,
            'source' => $resolved['source'] ?? 'ai_generation',
        ]);
    }
}
