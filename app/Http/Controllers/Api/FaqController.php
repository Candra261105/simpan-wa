<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

use App\Models\Chat;
use App\Models\FaqCluster;
use App\Services\RepeatedQuestionService;
use App\Support\ChatCategory;
use App\Support\PeriodFilter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;


class FaqController extends Controller
{
    public function __construct(
        private readonly RepeatedQuestionService $repeatedQuestions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $items = $this->repeatedQuestions->collectForUser($user, $year, $month, $wilayahFilter);

        // FILTER: Only show FAQs with meaningful data
        // - Must have at least 2 frequency OR
        // - Must have at least 2 unique sample question variations
        $items = $items->filter(function ($item) {
            $frequency = $item['frequency'] ?? 0;
            $samples = $item['samples'] ?? [];
            
            // Must have decent frequency
            if ($frequency < 2) {
                return false;
            }
            
            // Count unique, non-empty samples
            $uniqueSamples = collect($samples)
                ->filter(fn($s) => !empty(trim($s)))
                ->unique()
                ->count();
            
            // Show if either high frequency OR has multiple variations
            return $frequency >= 3 || $uniqueSamples >= 2;
        })->values();

        $totalFreq = $items->sum('frequency');
        $dbCount   = $items->where('source', 'database')->count();
        $tplCount  = $items->where('source', 'template')->count();
        $recCount  = $items->where('source', 'recorded')->count();

        return response()->json([
            'items'            => $items,
            'total_faq'        => $items->count(),
            'total_similar'    => $totalFreq,
            'accuracy_percent' => $items->isEmpty()
                ? 0
                : (int) round((($tplCount + $recCount) / max(1, $items->count())) * 100),
            'from_database'    => $dbCount,
            'from_template'    => $tplCount,
            'from_recorded'    => $recCount,
        ]);
    }

    public function variations(string $id, Request $request): JsonResponse
    {
        $user   = Auth::user();
        $source = $request->query('source', 'database');

        $question = $request->query('question', '');
        $answer   = $request->query('answer', '');

        if ($question === '' || $answer === '') {
            return response()->json(['error' => 'Parameter question dan answer wajib untuk grup database.'], 422);
        }

        $samples = $this->repeatedQuestions->sampleVariationsForGroup(
            $user,
            $question,
            $answer,
            questionContext: $request->query('question_context'),
            answerContext: $request->query('answer_context'),
        );

        return response()->json([
            'question' => $question,
            'samples'  => $samples,
        ]);
    }

    // ── Export FAQ sebagai PDF ────────────────────────────────────────────────

    public function downloadPdf(Request $request): Response
    {
        $user = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');
        $sections = $request->input('sections', 'sentiment,faq,clusters');
        if (is_string($sections)) {
            $sections = array_filter(array_map('trim', explode(',', $sections)));
        }

        $periodLabel = $month
            ? now()->setMonth($month)->translatedFormat('F') . ' ' . $year
            : 'Tahun ' . $year;

        $data = [
            'user'           => $user,
            'period'         => $periodLabel,
            'wilayah_filter' => $wilayahFilter,
            'exportDate'     => now()->translatedFormat('d F Y, H:i') . ' WIB',
            'sections'       => $sections,
        ];

        // 1. Data Sentiment (Statistik)
        if (in_array('sentiment', $sections)) {
            $data['sentiment'] = Chat::where('direction', 'inbound')
                ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
                ->when($user->isProvinsi() && $wilayahFilter, function ($q) use ($wilayahFilter) {
                    $q->where('wilayah', $wilayahFilter);
                })
                ->tap(fn($q) => PeriodFilter::apply($q, $year, $month))
                ->select('sentiment', DB::raw('COUNT(*) as count'))
                ->groupBy('sentiment')
                ->get()
                ->pluck('count', 'sentiment')
                ->toArray();
        }

        // 2. Data Pertanyaan Berulang
        if (in_array('faq', $sections)) {
            $data['items'] = $this->repeatedQuestions->collectForUser($user, $year, $month, $wilayahFilter);
        }

        // 3. Data Cluster AI
        if (in_array('clusters', $sections)) {
            $clustersQuery = FaqCluster::query();
            if ($user->isProvinsi() && $wilayahFilter) {
                $clustersQuery->whereHas('user', fn($q) => $q->where('wilayah', $wilayahFilter));
            } else {
                $clustersQuery->whereHas('user', fn($q) => $q->where('wilayah', $user->wilayah));
            }
            $data['clusters'] = $clustersQuery->orderByDesc('frequency')->get();
        }

        $pdf = Pdf::loadView('faq.pdf', $data);
        $pdf->setPaper('a4', 'portrait');

        $filename = 'laporan-analisis-pst-' . now()->format('YmdHis') . '.pdf';
        return $pdf->download($filename);
    }

    public function destroyCluster(string $id): JsonResponse
    {
        $user = Auth::user();
        $cluster = FaqCluster::findOrFail($id);

        if (! $user->isProvinsi() && $cluster->user->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $cluster->delete();
        return response()->json(['success' => true]);
    }

    public function updateClusterSamples(string $id, Request $request): JsonResponse
    {
        $user = Auth::user();
        $cluster = FaqCluster::findOrFail($id);

        if (! $user->isProvinsi() && $cluster->user->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'samples' => ['required', 'array'],
        ]);

        $cluster->update([
            'sample_questions' => $validated['samples']
        ]);

        return response()->json(['success' => true]);
    }

    // ── Export FAQ sebagai Dokumen Teks ────────────────────────────────────────

    public function exportFaq(Request $request): Response
    {
        $user = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $items = $this->repeatedQuestions->collectForUser($user, $year, $month, $wilayahFilter);

        $periodLabel = $month
            ? now()->setMonth($month)->format('F') . ' ' . $year
            : 'Tahun ' . $year;

        $exportDate = now()->translatedFormat('d F Y, H:i') . ' WIB';

        $lines   = [];
        $lines[] = str_repeat('=', 72);
        $lines[] = '  REKAP PERTANYAAN BERULANG — LAYANAN PST BPS BANGKA BELITUNG';
        $lines[] = str_repeat('=', 72);
        $lines[] = '';
        $lines[] = "Periode   : {$periodLabel}";
        $lines[] = "Wilayah   : " . ($wilayahFilter ?: ($user->wilayah ?? 'Provinsi Babel'));
        $lines[] = "Diekspor  : {$exportDate}";
        $lines[] = "Total FAQ : {$items->count()} topik";
        $lines[] = '';
        $lines[] = str_repeat('-', 72);
        $lines[] = '';

        foreach ($items as $idx => $item) {
            $no       = str_pad($idx + 1, 2, '0', STR_PAD_LEFT);
            $freq     = $item['frequency'] ?? 0;
            $cat      = $item['category'] ?? 'Umum';
            $source   = match ($item['source'] ?? '') {
                'template' => 'Template Auto-Reply',
                'recorded' => 'Rekaman Percakapan',
                default    => 'Database Chat',
            };

            $lines[] = "[{$no}] {$item['question']}";
            $lines[] = "     Kategori  : {$cat}";
            $lines[] = "     Frekuensi : {$freq} kali | Sumber: {$source}";
            $lines[] = '';
            $lines[] = "     JAWABAN:";

            $answerLines = explode("\n", wordwrap($item['answer'] ?? '—', 65, "\n", true));
            foreach ($answerLines as $al) {
                $lines[] = "     " . $al;
            }

            if (! empty($item['samples'])) {
                $lines[] = '';
                $lines[] = "     Variasi pertanyaan serupa:";
                foreach (array_slice($item['samples'], 0, 5) as $si => $s) {
                    $lines[] = "     " . ($si + 1) . ". " . $s;
                }
            }

            $lines[] = '';
            $lines[] = str_repeat('·', 72);
            $lines[] = '';
        }

        // Tambahkan cluster AI jika ada
        $clustersQuery = FaqCluster::query();
        if ($user->isProvinsi() && $wilayahFilter) {
            $clustersQuery->whereHas('user', fn($q) => $q->where('wilayah', $wilayahFilter));
        } else {
            $clustersQuery->whereHas('user', fn($q) => $q->where('wilayah', $user->wilayah));
        }
        
        $clusters = $clustersQuery
            ->orderByDesc('frequency')
            ->limit(10)
            ->get();

        if ($clusters->isNotEmpty()) {
            $lines[] = str_repeat('=', 72);
            $lines[] = '  CLUSTER TOPIK FAQ (ANALISIS AI)';
            $lines[] = str_repeat('=', 72);
            $lines[] = '';

            foreach ($clusters as $ci => $cluster) {
                $no = str_pad($ci + 1, 2, '0', STR_PAD_LEFT);
                $lines[] = "[{$no}] {$cluster->question_cluster} — {$cluster->frequency}x";
                if (! empty($cluster->sample_questions)) {
                    foreach (array_slice($cluster->sample_questions, 0, 3) as $sq) {
                        $lines[] = "     • {$sq}";
                    }
                }
                $lines[] = '';
            }
        }

        $lines[] = str_repeat('=', 72);
        $lines[] = '  Dokumen ini merupakan bahan evaluasi resmi layanan PST BPS Babel.';
        $lines[] = str_repeat('=', 72);

        $content  = implode("\n", $lines);
        $filename = 'faq-berulang-pst_' . now()->format('Ymd_His') . '.txt';

        return response($content, 200)
            ->header('Content-Type', 'text/plain')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"");
    }

    public function update(string $id, Request $request): JsonResponse
    {
        $user = Auth::user();
        $source = $request->input('source', 'recorded');
        
        // 1. Deteksi apakah ID adalah UUID (data dinamis dari database/cluster yang belum di-persist)
        $isUuid = strlen($id) === 36 && str_contains($id, '-');
        
        // 2. Cari record jika bukan 'new' dan bukan UUID
        $stat = (!$isUuid && $id !== 'new') ? \App\Models\RepeatedQuestionStat::find($id) : null;

        // 3. Jika sumber database atau ID baru/UUID, buat/update record di RepeatedQuestionStat
        if ($source === 'database' || $isUuid || $id === 'new') {
            $validated = $request->validate([
                'question' => ['required', 'string'],
                'original_question' => ['required', 'string'],
                'original_answer' => ['required', 'string'],
            ]);

            // Jika UUID, cari berdasarkan key untuk menghindari duplikasi saat persist
            if ($isUuid) {
                $stat = \App\Models\RepeatedQuestionStat::where('user_id', $user->id)
                    ->where('question_key', md5($validated['original_question']))
                    ->where('answer_key', md5($validated['original_answer']))
                    ->first();
            }

            if ($stat) {
                $stat->update(['question_sample' => $validated['question']]);
            } else {
                $stat = \App\Models\RepeatedQuestionStat::create([
                    'user_id' => $user->id,
                    'question_sample' => $validated['question'],
                    'answer_sample' => $validated['original_answer'] ?? '—',
                    'question_key' => md5($validated['original_question']),
                    'answer_key' => md5($validated['original_answer'] ?? '—'),
                    'hit_count' => 1,
                ]);
            }

            return response()->json(['success' => true, 'id' => $stat->id]);
        }



        if (!$stat) {
            return response()->json(['error' => 'Data tidak ditemukan'], 404);
        }

        if (!$user->isProvinsi() && $stat->user->wilayah !== $user->wilayah) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'question' => ['required', 'string'],
        ]);

        $stat->update([
            'question_sample' => $validated['question']
        ]);

        return response()->json(['success' => true]);
    }

    public function destroy(string $id, Request $request): JsonResponse
    {
        $user = Auth::user();

        // 1. Jika ID adalah UUID (36 karakter), ini data dinamis. Simpan ke blacklist.
        if (strlen($id) === 36 && str_contains($id, '-')) {
            $question = $request->query('question');
            $answer   = $request->query('answer');

            if ($question && $answer) {
                // Cari existing stat atau buat baru dengan hit_count 0 sebagai penanda blacklist
                $stat = \App\Models\RepeatedQuestionStat::where('user_id', $user->id)
                    ->where('question_key', md5($this->repeatedQuestions->normalize($question)))
                    ->where('answer_key', md5($this->repeatedQuestions->normalize($answer)))
                    ->first();

                if ($stat) {
                    // Jika sudah ada, update hit_count ke 0 (blacklist) atau hapus langsung
                    $stat->delete();
                } else {
                    // Jika belum ada, buat record baru dengan hit_count 0 sebagai penanda
                    \App\Models\RepeatedQuestionStat::create([
                        'user_id'         => $user->id,
                        'question_key'    => md5($this->repeatedQuestions->normalize($question)),
                        'answer_key'      => md5($this->repeatedQuestions->normalize($answer)),
                        'question_sample' => $question,
                        'answer_sample'   => $answer,
                        'hit_count'       => 0, // 0 = Blacklist
                    ]);
                }
            }

            return response()->json([
                'success' => true, 
                'message' => 'Data dinamis berhasil disembunyikan secara permanen.'
            ]);
        }

        // 2. Cari di database stats
        $stat = \App\Models\RepeatedQuestionStat::find($id);
        if ($stat) {
            if (! $user->isProvinsi() && $stat->user->wilayah !== $user->wilayah) {
                return response()->json(['error' => 'Forbidden'], 403);
            }
            $stat->delete();
            return response()->json(['success' => true]);
        }

        return response()->json(['error' => 'Data tidak ditemukan atau sudah dihapus.'], 404);
    }
}
