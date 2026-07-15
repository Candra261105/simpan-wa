<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\FaqCluster;
use App\Models\HandoverLog;
use App\Services\AiWorkflowService;
use App\Services\DashboardCacheService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Stats dashboard — di-cache 5 menit per user per periode.
     */
    public function stats(Request $request): JsonResponse
    {
        $user   = Auth::user();
        $period = $request->input('period', 'bulanan'); // harian, mingguan, bulanan, tahunan
        $cacheKey = DashboardCacheService::key('dashboard_stats', $user->id, $period, $user->wilayah);

        $data = Cache::remember($cacheKey, 300, function () use ($user, $period) {
            // ... (logika penentuan $start, $end, dll sama)
            switch ($period) {
                case 'harian':
                    $start = now()->startOfDay();
                    $end = now()->endOfDay();
                    $prevStart = now()->subDay()->startOfDay();
                    $prevEnd = now()->subDay()->endOfDay();
                    $compareLabel = 'Kemarin';
                    break;
                case 'mingguan':
                    $start = now()->startOfWeek();
                    $end = now()->endOfWeek();
                    $prevStart = now()->subWeek()->startOfWeek();
                    $prevEnd = now()->subWeek()->endOfWeek();
                    $compareLabel = 'Minggu Lalu';
                    break;
                case 'tahunan':
                    $start = now()->startOfYear();
                    $end = now()->endOfYear();
                    $prevStart = now()->subYear()->startOfYear();
                    $prevEnd = now()->subYear()->endOfYear();
                    $compareLabel = 'Tahun Lalu';
                    break;
                case 'bulanan':
                default:
                    $start = now()->startOfMonth();
                    $end = now()->endOfMonth();
                    $prevStart = now()->subMonth()->startOfMonth();
                    $prevEnd = now()->subMonth()->endOfMonth();
                    $compareLabel = 'Bulan Lalu';
                    break;
            }

            // OPTIMASI: Gunakan scope untuk readability dan konsistensi filter wilayah
            $base = Chat::where('wilayah', $user->wilayah);

            // Semua stats periode ini dalam SATU query aggregate dengan conditional sum
            $currentStats = (clone $base)
                ->whereBetween('timestamp', [$start, $end])
                ->inbound()
                ->selectRaw('
                    COUNT(*) as total_messages,
                    COUNT(DISTINCT contact_number) as total_contacts,
                    SUM(is_auto_replied) as auto_replies,
                    SUM(message_type = "audio") as voice_messages,
                    SUM(CASE WHEN is_auto_replied = 1 OR status = "replied" THEN 1 ELSE 0 END) as terjawab,
                    COUNT(DISTINCT CASE WHEN status IN ("unread", "read") AND is_auto_replied = 0 THEN contact_number ELSE NULL END) as dalam_proses,
                    SUM(CASE WHEN status = "forwarded" THEN 1 ELSE 0 END) as dialihkan
                ')
                ->first();
            
            // ... (sisanya sama, tapi pastikan menggunakan scope)

            $currentHandovers = HandoverLog::whereHas('chat', fn($cq) => $cq->where('wilayah', $user->wilayah))
                ->whereBetween('created_at', [$start, $end])
                ->count();

            // Stats periode pembanding
            $prevStats = (clone $base)
                ->whereBetween('timestamp', [$prevStart, $prevEnd])
                ->where('direction', 'inbound')
                ->selectRaw('COUNT(*) as total_messages, COUNT(DISTINCT contact_number) as total_contacts')
                ->first();

            // Sentimen di periode terpilih
            $sentiments = (clone $base)
                ->where('direction', 'inbound')
                ->whereBetween('timestamp', [$start, $end])
                ->select('sentiment', DB::raw('COUNT(*) as count'))
                ->groupBy('sentiment')
                ->get()
                ->keyBy('sentiment');

            // Sebaran wilayah untuk peta — semua user hanya lihat wilayahnya sendiri
            $regions = Chat::where('direction', 'inbound')
                ->where('chats.wilayah', $user->wilayah)
                ->whereBetween('chats.timestamp', [$start, $end])
                ->select('wilayah as region', DB::raw('COUNT(*) as count'))
                ->groupBy('wilayah')
                ->orderByDesc('count')
                ->get()
                ->toArray();

            // Data geo untuk UI Peta Sebaran
            $geoStats = [];
            $allOffices = \App\Support\WilayahCatalog::all();
            $rawGeo = Chat::where('direction', 'inbound')
                ->where('wilayah', $user->wilayah)
                ->whereBetween('chats.timestamp', [$start, $end])
                ->select('wilayah as region', DB::raw('COUNT(*) as count'))
                ->groupBy('wilayah')
                ->get()
                ->keyBy('region');

            foreach ($allOffices as $office) {
                $geoStats[$office] = (int) ($rawGeo->get($office)?->count ?? 0);
            }

            // 5 kontak dengan pesan unread terbaru (dan belum dibalas)
            $recentUnread = (clone $base)
                ->where('direction', 'inbound')
                ->where('status', 'unread')
                ->whereIn('id', function($query) use ($user) {
                    // Ambil pesan inbound unread terbaru per kontak
                    $query->select(DB::raw('MAX(id)'))
                        ->from('chats')
                        ->where('direction', 'inbound')
                        ->where('status', 'unread')
                        ->where('wilayah', $user->wilayah)
                        ->groupBy('contact_number');
                })
                ->whereNotExists(function($query) {
                    // Exclude jika ada pesan outbound (balasan) yang lebih baru dari pesan unread tersebut
                    $query->select(DB::raw(1))
                        ->from('chats as c2')
                        ->whereColumn('c2.contact_number', 'chats.contact_number')
                        ->whereColumn('c2.wilayah', 'chats.wilayah')
                        ->where('c2.direction', 'outbound')
                        ->whereColumn('c2.timestamp', '>=', 'chats.timestamp');
                })
                ->select(['id', 'contact_name', 'contact_number', 'message', 'message_type', 'sentiment', 'timestamp'])
                ->orderBy('timestamp', 'desc')
                ->limit(5)
                ->get();

            return [
                'period' => $period,
                'compareLabel' => $compareLabel,
                'current' => [
                    'messages'       => (int) ($currentStats->total_messages ?? 0),
                    'contacts'       => (int) ($currentStats->total_contacts ?? 0),
                    'auto_replies'   => (int) ($currentStats->auto_replies ?? 0),
                    'voice_messages' => (int) ($currentStats->voice_messages ?? 0),
                    'handovers'      => $currentHandovers,
                    'status_terjawab' => (int) ($currentStats->terjawab ?? 0),
                    'status_dalam_proses' => (int) ($currentStats->dalam_proses ?? 0),
                    'status_dialihkan' => (int) ($currentStats->dialihkan ?? 0),
                ],
                'previous' => [
                    'messages'  => (int) ($prevStats->total_messages ?? 0),
                    'contacts'  => (int) ($prevStats->total_contacts ?? 0),
                ],
                'sentiments' => [
                    'positif' => (int) ($sentiments->get('positif')?->count ?? 0),
                    'netral'  => (int) ($sentiments->get('netral')?->count  ?? 0),
                    'negatif' => (int) ($sentiments->get('negatif')?->count ?? 0),
                ],
                'regions'      => $regions,
                'geoStats'     => $geoStats,
                'recentUnread' => $recentUnread,
            ];
        });

        return response()->json($data);
    }

    /**
     * Chart data — mendukung filter harian, mingguan, bulanan, tahunan.
     */
    public function chartData(Request $request): JsonResponse
    {
        $user   = Auth::user();
        $period = $request->input('period', 'bulanan');
        $year   = (int) $request->input('year', now()->year);
        $month  = $request->input('month');

        $cacheKey = DashboardCacheService::key('dashboard_chart', $user->id, "{$period}_{$year}_{$month}", $user->wilayah);

        $data = Cache::remember($cacheKey, 600, function () use ($user, $period, $year, $month) {
            $q = Chat::where('direction', 'inbound')
                ->where('wilayah', $user->wilayah);

            if ($period === 'harian') {
                $start = now()->startOfDay();
                $end = now()->endOfDay();
                $results = $q->whereBetween('timestamp', [$start, $end])
                    ->select(DB::raw('HOUR(timestamp) as hour'), DB::raw('COUNT(*) as count'))
                    ->groupBy('hour')
                    ->get()
                    ->keyBy('hour');

                $res = [];
                for ($i = 0; $i < 24; $i++) {
                    $res[] = [
                        'label' => str_pad($i, 2, '0', STR_PAD_LEFT) . ':00',
                        'messages' => (int) ($results->get($i)?->count ?? 0)
                    ];
                }
                return $res;
            }

            if ($period === 'mingguan') {
                $start = now()->startOfWeek();
                $end = now()->endOfWeek();
                $results = $q->whereBetween('timestamp', [$start, $end])
                    ->select(DB::raw('WEEKDAY(timestamp) as day_index'), DB::raw('COUNT(*) as count'))
                    ->groupBy('day_index')
                    ->get()
                    ->keyBy('day_index');

                $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
                $res = [];
                foreach ($days as $index => $dayName) {
                    $res[] = [
                        'label' => $dayName,
                        'messages' => (int) ($results->get($index)?->count ?? 0)
                    ];
                }
                return $res;
            }

            if ($period === 'tahunan') {
                $results = $q->whereYear('timestamp', $year)
                    ->select(DB::raw('MONTH(timestamp) as month'), DB::raw('COUNT(*) as count'))
                    ->groupBy('month')
                    ->get()
                    ->keyBy('month');

                $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                $res = [];
                foreach ($months as $index => $monthName) {
                    $res[] = [
                        'label' => $monthName,
                        'messages' => (int) ($results->get($index + 1)?->count ?? 0)
                    ];
                }
                return $res;
            }

            // Default: bulanan
            $targetMonth = $month ? (int)$month : now()->month;
            $results = $q->whereYear('timestamp', $year)
                ->whereMonth('timestamp', $targetMonth)
                ->select(DB::raw('DAY(timestamp) as day'), DB::raw('COUNT(*) as count'))
                ->groupBy('day')
                ->get()
                ->keyBy('day');

            $daysInMonth = Carbon::create($year, $targetMonth, 1)->daysInMonth;
            $res = [];
            for ($i = 1; $i <= $daysInMonth; $i++) {
                $res[] = [
                    'label' => "Tgl $i",
                    'messages' => (int) ($results->get($i)?->count ?? 0)
                ];
            }
            return $res;
        });

        return response()->json($data);
    }

    /**
     * Poll status dari AI operation.
     */
    public function operationStatus(string $id): JsonResponse
    {
        $op = \App\Models\AiOperation::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        return response()->json([
            'success' => (bool) $op,
            'operation' => $op ? [
                'id'           => $op->id,
                'type'         => $op->type,
                'status'       => $op->status,
                'progress'     => $op->progress,
                'error_message' => $op->error_message,
                'output_data'  => $op->output_data,
                'started_at'   => $op->started_at,
                'completed_at' => $op->completed_at,
            ] : null,
        ]);
    }

    /**
     * AI Agent Analysis — menyajikan evaluasi analitik kualitas layanan
     * dengan 6 seksi: Ringkasan, Sentimen per Wilayah, FAQ, Percakapan Terbaru,
     * Status Provider AI, dan Rekomendasi Dinamis.
     */
    public function generateAiAnalysis(Request $request, \App\Services\AI\AIProviderManager $aiManager): JsonResponse
    {
        $user = Auth::user();
        $period = $request->input('period', 'bulanan');
        $regenerate = $request->input('regenerate', false);
        $wilayahFilter = $request->input('wilayah');

        $cacheKey = "ai_analysis_v2_{$user->id}_{$period}_" . ($wilayahFilter ?? 'semua');

        if (! $regenerate && Cache::has($cacheKey)) {
            return response()->json([
                'success' => true,
                'analysis' => Cache::get($cacheKey),
                'operation_id' => null,
                'cached' => true,
            ]);
        }

        // ── Track operation ──────────────────────────────────────
        $workflow = app(AiWorkflowService::class);
        $op = $workflow->startOperation('analysis', $user, [
            'period'  => $period,
            'wilayah' => $wilayahFilter,
            'regenerate' => $regenerate,
        ], 'DashboardController::generateAiAnalysis');

        try {
            switch ($period) {
                case 'harian':
                    $start = now()->startOfDay();
                    $end = now()->endOfDay();
                    break;
                case 'mingguan':
                    $start = now()->startOfWeek();
                    $end = now()->endOfWeek();
                    break;
                case 'tahunan':
                    $start = now()->startOfYear();
                    $end = now()->endOfYear();
                    break;
                case 'bulanan':
                default:
                    $start = now()->startOfMonth();
                    $end = now()->endOfMonth();
                    break;
            }

            $base = Chat::where('chats.wilayah', $user->wilayah)
                ->when($user->isProvinsi() && $wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                    if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                        $q->where('chats.wilayah', $wilayahFilter)
                          ->orWhere('chats.wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    } else {
                        $q->where('chats.wilayah', $wilayahFilter);
                    }
                });

            // ── 1. Ringkasan Hari Ini ─────────────────────────────
            $stats = (clone $base)
                ->whereBetween('timestamp', [$start, $end])
                ->where('direction', 'inbound')
                ->selectRaw('
                    COUNT(*) as total_messages,
                    COUNT(DISTINCT contact_number) as total_contacts,
                    SUM(message_type = "audio") as voice_messages,
                    SUM(CASE WHEN is_auto_replied = 1 OR status = "replied" THEN 1 ELSE 0 END) as terjawab,
                    SUM(CASE WHEN status IN ("unread", "read") AND is_auto_replied = 0 THEN 1 ELSE 0 END) as dalam_proses,
                    SUM(CASE WHEN status = "forwarded" THEN 1 ELSE 0 END) as dialihkan
                ')
                ->first();

            $handovers = HandoverLog::whereHas('chat', fn($cq) => $cq->where('wilayah', $user->wilayah))
                ->when($user->isProvinsi() && $wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                    $q->whereHas('chat', function($cq) use ($wilayahFilter) {
                        $cq->where('wilayah', $wilayahFilter);
                    });
                })
                ->whereBetween('created_at', [$start, $end])
                ->count();

            // ── 2. Analisis Sentimen + Breakdown per Wilayah ────
            $sentiments = (clone $base)
                ->where('direction', 'inbound')
                ->whereBetween('timestamp', [$start, $end])
                ->select('sentiment', DB::raw('COUNT(*) as count'))
                ->groupBy('sentiment')
                ->get()
                ->keyBy('sentiment');

            $posCount = (int) ($sentiments->get('positif')?->count ?? 0);
            $netCount = (int) ($sentiments->get('netral')?->count ?? 0);
            $negCount = (int) ($sentiments->get('negatif')?->count ?? 0);
            $totSentiment = $posCount + $netCount + $negCount;
            $posPct = $totSentiment > 0 ? round(($posCount / $totSentiment) * 100, 1) : 0;
            $negPct = $totSentiment > 0 ? round(($negCount / $totSentiment) * 100, 1) : 0;

            $sentimenWilayah = '';
            if ($user->isProvinsi()) {
                $raw = (clone $base)
                    ->where('direction', 'inbound')
                    ->whereBetween('timestamp', [$start, $end])
                    ->join('users', 'chats.user_id', '=', 'users.id')
                    ->select('users.wilayah as wilayah', 'sentiment', DB::raw('COUNT(*) as count'))
                    ->groupBy('users.wilayah', 'sentiment')
                    ->get()
                    ->groupBy('wilayah');

                $lines = [];
                foreach ($raw as $wil => $rows) {
                    $p = (int) ($rows->where('sentiment', 'positif')->first()?->count ?? 0);
                    $n = (int) ($rows->where('sentiment', 'netral')->first()?->count ?? 0);
                    $neg = (int) ($rows->where('sentiment', 'negatif')->first()?->count ?? 0);
                    $total = $p + $n + $neg;
                    $short = preg_replace('/^BPS\s+/', '', $wil);
                    if ($total > 0) {
                        $lines[] = "- {$short}: Pos {$p} (" . round(($p/$total)*100) . "%) / Net {$n} / Neg {$neg} (" . round(($neg/$total)*100) . "%)";
                    }
                }
                $sentimenWilayah = implode("\n", $lines);
            }

            // ── 3. Pertanyaan Terbanyak (FAQ) ────────────────────
            $clusterList = Cache::remember("ai_analysis_clusters_{$user->id}_{$wilayahFilter}", 3600, function() use ($user, $wilayahFilter) {
                return FaqCluster::whereHas('user', fn($uq) => $uq->where('wilayah', $user->wilayah))
                    ->when($user->isProvinsi() && $wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                        $q->whereHas('user', function($query) use ($wilayahFilter) {
                            if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                                $query->where('wilayah', $wilayahFilter)
                                      ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                            } else {
                                $query->where('wilayah', $wilayahFilter);
                            }
                        });
                    })
                    ->orderByDesc('frequency')
                    ->limit(5)
                    ->get()
                    ->map(fn($c) => "- Topik: {$c->question_cluster} (Frequensi: {$c->frequency}x)")
                    ->implode("\n");
            });

            // ── 4. Ringkasan Percakapan Terbaru ──────────────────
            $recentChats = (clone $base)
                ->inbound()
                ->select(['timestamp', 'sentiment', 'message'])
                ->orderBy('timestamp', 'desc')
                ->limit(8)
                ->get()
                ->map(fn($c) => "[{$c->timestamp->format('H:i')}] [{$c->sentiment}] " . mb_substr($c->message, 0, 80) . (mb_strlen($c->message) > 80 ? '...' : ''))
                ->implode("\n");

            // ── 5. Status Provider AI ────────────────────────────
            $providers = \App\Models\ProviderApiKey::where('is_active', true)
                ->select(['provider', 'status', 'status_message', 'last_checked_at'])
                ->get()
                ->keyBy('provider');

            $providerLines = [];
            foreach (['groq' => 'Groq', 'gemini' => 'Gemini', 'deepseek' => 'DeepSeek', 'ollama' => 'Ollama'] as $key => $label) {
                $p = $providers->get($key);
                if ($p) {
                    $providerLines[] = "- {$label}: " . ($p->status === 'valid' ? 'Aktif' : ($p->status === 'invalid' ? 'Error' : 'Tidak Aktif')) . " (cek " . ($p->last_checked_at ? $p->last_checked_at->diffForHumans() : '-') . ")";
                } else {
                    $providerLines[] = "- {$label}: " . (config("ai.{$key}.enabled", false) ? 'Terkonfigurasi' : 'Nonaktif');
                }
            }
            $providerStatus = implode("\n", $providerLines);

            // ── 6. Bangun Prompt ──────────────────────────────────
            $wilayahLabel = $request->input('wilayah') ?? $user->wilayah ?? 'BPS';
            $periodLabel = ucfirst($period);

            $prompt = "Anda adalah AI Agent Evaluasi Kualitas Layanan WhatsApp PST {$wilayahLabel}.\n"
                . "Tugas Anda: berdasarkan DATA RIIL di bawah, buat evaluasi 6 seksi.\n"
                . "Gunakan bahasa Indonesia profesional, ringkas, dan data-driven.\n\n"
                . "ATURAN FORMAT (WAJIB):\n"
                . "1. Tulis dengan teks biasa rapi dan jelas. JANGAN gunakan karakter garis atau tabel.\n"
                . "2. Gunakan tanda baca yang benar. Angka ditulis dengan digit (150 bukan seratus lima puluh).\n"
                . "3. Setiap seksi dipisahkan oleh baris kosong, bukan garis pemisah.\n"
                . "4. Gunakan ### hanya untuk judul seksi. Isi seksi gunakan bullet point (-) dan paragraf.\n"
                . "5. Cantumkan data dan wilayah secara spesifik.\n\n"
                . "--- DATA RIIL ---\n\n"
                . "=== 1. RINGKASAN LAYANAN ===\n"
                . "Periode: {$periodLabel}\n"
                . "- Total Pesan Masuk: " . ($stats->total_messages ?? 0) . "\n"
                . "- Total Kontak Unik: " . ($stats->total_contacts ?? 0) . "\n"
                . "- Sudah Dibalas (Selesai): " . ($stats->terjawab ?? 0) . "\n"
                . "- Belum Dibalas (Menunggu): " . ($stats->dalam_proses ?? 0) . "\n"
                . "- Dialihkan/Eskalasi: " . ($stats->dialihkan ?? 0) . "\n"
                . "- Handover ke Petugas: {$handovers}\n"
                . "- Pesan Suara: " . ($stats->voice_messages ?? 0) . "\n\n"
                . "=== 2. ANALISIS SENTIMEN ===\n"
                . "Global:\n"
                . "- Positif: {$posCount} ({$posPct}%)\n"
                . "- Netral: {$netCount}\n"
                . "- Negatif: {$negCount} ({$negPct}%)\n"
                . ($sentimenWilayah ? "\nBreakdown per Wilayah:\n{$sentimenWilayah}\n" : "\n(Semua data untuk wilayah ini)\n") . "\n"
                . "=== 3. PERTANYAAN TERBANYAK (FAQ) ===\n"
                . ($clusterList ?: "- (Belum ada data cluster)\n") . "\n\n"
                . "=== 4. PERCAKAPAN TERBARU ===\n"
                . ($recentChats ?: "- (Belum ada pesan)\n") . "\n\n"
                . "=== 5. STATUS PROVIDER AI ===\n"
                . $providerStatus . "\n\n"
                . "=== 6. REKOMENDASI LAYANAN ===\n"
                . "(Berdasarkan data di atas, buat rekomendasi dinamis yang spesifik dan taktis)\n\n"
                . "--- FORMAT OUTPUT ---\n"
                . "Tulis persis 6 seksi berikut:\n\n"
                . "### Ringkasan Layanan\nNarasi singkat: volume pesan, kontak unik, status balasan periode ini. Gunakan kalimat utuh, bukan poin-poin.\n\n"
                . "### Analisis Sentimen\nSebut distribusi global. Sorot wilayah dengan sentimen negatif tertinggi jika ada. Gunakan bullet point.\n\n"
                . "### Pertanyaan Terbanyak\nDaftar topik paling sering muncul dan saran template jawaban. Gunakan nomor urut.\n\n"
                . "### Percakapan Terbaru\nSajikan 3 hingga 5 pesan terbaru dengan label sentimen dan jam. Format: [Nama/Wilayah] pesan - (sentimen).\n\n"
                . "### Status Provider AI\nTulis ulang status provider dari data di atas. Format: Nama Provider: status.\n\n"
                . "### Rekomendasi Layanan\n2 hingga 4 rekomendasi spesifik berdasarkan data nyata. Gunakan bullet point.";

            // ── Buat structured fallback berbasis data ──────────
            $makeFallback = function() use ($stats, $posCount, $posPct, $netCount, $negCount, $negPct, $totSentiment, $sentimenWilayah, $clusterList, $recentChats, $providerStatus, $handovers) {
                $terjawab = $stats->terjawab ?? 0;
                $dalamProses = $stats->dalam_proses ?? 0;
                $total = $stats->total_messages ?? 0;
                $kontak = $stats->total_contacts ?? 0;
                $dialihkan = $stats->dialihkan ?? 0;

                $s = "### Ringkasan Layanan\n\n";
                $s .= "Periode ini tercatat {$total} pesan masuk dari {$kontak} kontak unik. ";
                $s .= "Sebanyak {$terjawab} pesan sudah dibalas, {$dalamProses} masih menunggu. ";
                $s .= "Ada {$dialihkan} eskalasi dan {$handovers} handover petugas.\n\n";

                $s .= "### Analisis Sentimen\n\n";
                $s .= "Distribusi sentimen: positif {$posCount} ({$posPct}%), netral {$netCount}, negatif {$negCount} ({$negPct}%)\n";
                if ($sentimenWilayah) {
                    $s .= "\nBreakdown per wilayah:\n{$sentimenWilayah}\n";
                }
                $s .= "\n";

                $s .= "### Pertanyaan Terbanyak\n\n";
                $s .= ($clusterList ?: "Belum ada data cluster FAQ. Jalankan fitur Trending Topik untuk melihat pola pertanyaan.\n") . "\n";

                $s .= "### Percakapan Terbaru\n\n";
                $s .= ($recentChats ?: "Belum ada percakapan pada periode ini.\n") . "\n";

                $s .= "### Status Provider AI\n\n";
                $s .= $providerStatus . "\n";

                $s .= "### Rekomendasi Layanan\n\n";
                $recs = [];
                if ($dalamProses > 0) {
                    $recs[] = "- Prioritaskan {$dalamProses} pesan menunggu, bagi tugas petugas untuk merespon dalam 1x24 jam.";
                }
                if ($dialihkan > 0) {
                    $recs[] = "- Evaluasi {$dialihkan} eskalasi, apakah perlu template jawaban khusus untuk topik yang sering dialihkan.";
                }
                if ($negCount > 0 && $totSentiment > 0 && ($negCount / $totSentiment) > 0.1) {
                    $recs[] = "- Sentimen negatif {$negPct}%, lakukan quality assurance pada percakapan tersebut dan tindak lanjuti ke kontak terkait.";
                }
                if (! $clusterList) {
                    $recs[] = "- Jalankan Analisis AI pada menu Trending Topik untuk mengidentifikasi pola pertanyaan masyarakat.";
                }
                if (empty($recs)) {
                    $recs[] = "- Layanan berjalan lancar, pertahankan response time dan kualitas jawaban.";
                    $recs[] = "- Monitoring rutin untuk mendeteksi perubahan pola interaksi masyarakat.";
                }
                $s .= implode("\n", $recs);

                return $s;
            };

            // ── Proses AI ─────────────────────────────────────────
            $workflow->markProgress($op, 30);

            if (($stats->total_messages ?? 0) == 0) {
                $analysis = "### Ringkasan Layanan\n- Belum ada pesan masuk pada periode {$periodLabel}.\n- Pastikan filter periode sudah benar.\n\n### Rekomendasi\n- Cek halaman Dokumentasi Chat untuk memastikan data masuk ke database.\n- Jika data sudah ada, coba refresh halaman.";
                Cache::put($cacheKey, $analysis, 900);
                $workflow->markCompleted($op, $analysis, 'none', null);
                return response()->json(['success' => true, 'analysis' => $analysis, 'operation_id' => $op->id]);
            }

            $workflow->markProgress($op, 50);

            $analysis = $aiManager->generateForUseCase('analysis', $prompt, ['max_tokens' => 2000]);

            $workflow->markProgress($op, 80);

            if (empty($analysis) || str_contains($analysis, 'Analisis AI sementara tidak tersedia') || ! str_contains($analysis, '###')) {
                $analysis = $makeFallback();
            }

            Cache::put($cacheKey, $analysis, 900);
            $workflow->markCompleted($op, $analysis);

            return response()->json([
                'success' => true,
                'analysis' => $analysis,
                'operation_id' => $op->id,
            ]);
        } catch (\Throwable $e) {
            $workflow->markFailed($op, $e->getMessage());
            \Log::error('Dashboard AI analysis error', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'success' => true,
                'analysis' => "### Ringkasan Layanan\n- Data operasional tersedia namun evaluasi AI gagal diproses.\n- Silakan coba lagi atau periksa konfigurasi AI.\n\n### Rekomendasi\n- Cek API key di menu Pengaturan AI.\n- Gunakan halaman Monitoring untuk melihat data real-time."
            ]);
        }
    }
}
