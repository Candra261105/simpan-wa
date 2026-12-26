<?php

namespace App\Console\Commands;

use App\Casts\DeterministicEncrypted;
use App\Models\Chat;
use App\Models\ConversationSummary;
use App\Services\AI\AIFailoverService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * F6 — Ringkasan percakapan otomatis.
 *
 * Untuk setiap percakapan (wilayah + kontak) yang sudah tidak aktif minimal
 * --stale-minutes, buat ringkasan (AI bila tersedia, fallback ekstraktif)
 * dan simpan ke conversation_summaries.
 */
class SummarizeConversationsCommand extends Command
{
    protected $signature = 'chats:summarize
                            {--stale-minutes=30 : Percakapan dianggap selesai bila tidak ada aktivitas selama N menit}
                            {--limit=50 : Maksimal percakapan per eksekusi}
                            {--force : Ringkasan ulang meski ringkasan sudah mutakhir}';

    protected $description = 'Buat ringkasan otomatis percakapan WhatsApp yang sudah selesai';

    public function handle(AIFailoverService $ai): int
    {
        $staleMinutes = max(1, (int) $this->option('stale-minutes'));
        $limit = max(1, (int) $this->option('limit'));
        $force = (bool) $this->option('force');

        $since = now()->subDays(14);

        // contact_number terenkripsi deterministik → GROUP BY tetap aman.
        $conversations = Chat::query()
            ->selectRaw('wilayah, contact_number, COUNT(*) as total_messages, MAX(timestamp) as last_at, SUM(CASE WHEN needs_human = 1 THEN 1 ELSE 0 END) as human_flags')
            ->where('timestamp', '>=', $since)
            ->whereNotNull('wilayah')
            ->groupBy('wilayah', 'contact_number')
            ->orderByDesc('last_at')
            ->get();

        $processed = 0;
        $skipped = 0;

        foreach ($conversations as $row) {
            if ($processed >= $limit) {
                break;
            }

            // contact_number pada model hasil selectRaw masih berupa ciphertext di raw attribute.
            $contactNumber = $this->resolveContactNumber($row);

            $lastAt = $row->last_at ? Carbon::parse($row->last_at) : null;
            if (! $lastAt || $lastAt->gt(now()->subMinutes($staleMinutes))) {
                $skipped++;

                continue;
            }

            $summary = ConversationSummary::forContact($row->wilayah, $contactNumber)->first();

            if (! $force && $summary && $summary->generated_at && $summary->generated_at->gte($lastAt)) {
                $skipped++;

                continue;
            }

            $messages = Chat::where('wilayah', $row->wilayah)
                ->where('contact_number', $contactNumber)
                ->orderByDesc('timestamp')
                ->limit(60)
                ->get(['id', 'contact_number', 'contact_name', 'message', 'direction', 'sentiment', 'timestamp', 'needs_human', 'priority'])
                ->sortBy('timestamp')->values();

            if ($messages->isEmpty()) {
                continue;
            }

            $text = $this->buildSummary($ai, $messages);
            $contactName = $messages->last(fn ($m) => ! empty($m->contact_name))?->contact_name;
            $sentiment = $this->dominantSentiment($messages);
            $priority = $this->dominantPriority($messages);

            if ($summary) {
                $summary->update([
                    'contact_name' => $contactName,
                    'summary' => $text,
                    'sentiment' => $sentiment,
                    'priority' => $priority,
                    'message_count' => $messages->count(),
                    'generated_at' => now(),
                ]);
            } else {
                ConversationSummary::create([
                    'id' => (string) Str::uuid(),
                    'wilayah' => $row->wilayah,
                    'contact_number' => $contactNumber,
                    'contact_name' => $contactName,
                    'summary' => $text,
                    'sentiment' => $sentiment,
                    'priority' => $priority,
                    'message_count' => $messages->count(),
                    'generated_at' => now(),
                ]);
            }

            $processed++;
        }

        $this->info("Ringkasan percakapan diproses: {$processed}, dilewati: {$skipped}");
        Log::info('chats:summarize selesai', ['processed' => $processed, 'skipped' => $skipped]);

        return self::SUCCESS;
    }

    private function resolveContactNumber(object $row): string
    {
        $raw = (string) $row->getRawOriginal('contact_number');

        return (string) DeterministicEncrypted::decryptValue($raw);
    }

    private function buildSummary(AIFailoverService $ai, $messages): string
    {
        $transcript = $messages->map(function (Chat $m) {
            $who = $m->direction === 'inbound' ? 'Pelanggan' : 'Petugas';
            $text = Str::limit((string) ($m->message ?? ''), 300);

            return "{$who}: {$text}";
        })->implode("\n");

        try {
            $result = $ai->generate(
                "Buat ringkasan singkat percakapan layanan WhatsApp BPS berikut dalam Bahasa Indonesia (maksimal 3 kalimat): tujuan pelanggan, jawaban/petugas yang menangani, dan status akhir.\n\n{$transcript}",
                ['max_tokens' => 220, 'temperature' => 0.2]
            );

            if (($result['success'] ?? false) && trim((string) ($result['response'] ?? '')) !== '') {
                return trim((string) $result['response']);
            }
        } catch (\Throwable $e) {
            Log::debug('chats:summarize AI gagal, pakai fallback', ['error' => $e->getMessage()]);
        }

        // Fallback ekstraktif lokal
        $inbound = $messages->where('direction', 'inbound')->values();
        $outbound = $messages->where('direction', 'outbound')->values();
        $firstQ = $inbound->first()?->message;
        $lastA = $outbound->last()?->message;

        $parts = ["Percakapan terdiri dari {$messages->count()} pesan ({$inbound->count()} masuk, {$outbound->count()} keluar)."];

        if ($firstQ) {
            $parts[] = 'Pertanyaan awal: '.Str::limit($firstQ, 180);
        }
        if ($lastA) {
            $parts[] = 'Tanggapan terakhir: '.Str::limit($lastA, 180);
        }
        if ($inbound->isEmpty()) {
            $parts[] = 'Belum ada pesan masuk dari pelanggan.';
        } elseif (! $lastA && $inbound->count() > 0) {
            $parts[] = 'Belum ada balasan petugas.';
        }

        return implode(' ', $parts);
    }

    private function dominantSentiment($messages): ?string
    {
        $counts = $messages->where('direction', 'inbound')->pluck('sentiment')->filter()->countBy();
        if ($counts->isEmpty()) {
            return null;
        }

        foreach (['negatif', 'positif', 'netral'] as $priority) {
            if ($counts->has($priority)) {
                return $priority;
            }
        }

        return $counts->sortDesc()->keys()->first();
    }

    private function dominantPriority($messages): string
    {
        $order = ['urgent' => 4, 'high' => 3, 'normal' => 2, 'low' => 1];
        $best = 'normal';
        $bestScore = 2;

        foreach ($messages as $m) {
            $score = $order[$m->priority ?? 'normal'] ?? 2;
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $m->priority;
            }
        }

        return $best;
    }
}
