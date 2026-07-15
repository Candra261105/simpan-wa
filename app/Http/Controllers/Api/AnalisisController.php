<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\FaqCluster;
use App\Models\HandoverLog;
use App\Support\ChatCategory;
use App\Support\PeriodFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnalisisController extends Controller
{
    public function __construct(private readonly \App\Services\AI\AIProviderManager $aiManager) {}

    public function sentiment(Request $request): JsonResponse
    {
        $user = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $data = Chat::where('direction', 'inbound')
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->when($wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                    $q->where(function($wq) use ($wilayahFilter) {
                        $wq->where('wilayah', $wilayahFilter)
                           ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    });
                } else {
                    $q->where('wilayah', $wilayahFilter);
                }
            })
            ->tap(fn ($q) => PeriodFilter::apply($q, $year, $month))
            ->select('sentiment', DB::raw('COUNT(*) as count'), DB::raw('DATE(timestamp) as date'))
            ->groupBy('sentiment', 'date')
            ->orderBy('date')
            ->get();

        return response()->json($data);
    }

    public function faqAnalysis(Request $request): JsonResponse
    {
        $user = Auth::user();
        $wilayahFilter = $request->input('wilayah');

        $clusters = FaqCluster::query()
            ->when(! $user->isProvinsi(), fn ($q) => $q->whereHas('user', fn($uq) => $uq->where('wilayah', $user->wilayah)))
            ->when($wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                $q->whereHas('user', function($uq) use ($wilayahFilter) {
                    if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                        $uq->where('wilayah', $wilayahFilter)
                           ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    } else {
                        $uq->where('wilayah', $wilayahFilter);
                    }
                });
            })
            ->orderByDesc('frequency')
            ->limit(20)
            ->get()
            ->filter(function (FaqCluster $cluster) {
                $samples = $cluster->sample_questions ?? [];
                if (!is_array($samples) || count($samples) < 1) {
                    return false;
                }
                $hasMeaningful = false;
                foreach ($samples as $sample) {
                    if (ChatCategory::detect((string) $sample) !== 'Lainnya') {
                        $hasMeaningful = true;
                        break;
                    }
                }
                return $hasMeaningful;
            })
            ->values();

        // Extra: Generate Word Cloud / Key Topics extraction from database messages
        $messages = Chat::where('direction', 'inbound')
            ->where('message_type', 'text')
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->when($wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                    $q->where(function($wq) use ($wilayahFilter) {
                        $wq->where('wilayah', $wilayahFilter)
                           ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung');
                    });
                } else {
                    $q->where('wilayah', $wilayahFilter);
                }
            })
            ->limit(100)
            ->pluck('message');

        $wordsMap = [];
        $stopWords = [
            'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'ini', 'itu', 'saya', 'bisa', 'mau', 'tanya', 'ada', 
            'bapak', 'ibu', 'halo', 'selamat', 'pagi', 'siang', 'sore', 'malam', 'dengan', 'saya', 'apakah', 
            'bagaimana', 'berapa', 'kapan', 'kalau', 'kami', 'kita', 'berikan', 'alamat', 'terimakasih', 
            'bangkabelitung', 'wkwk', 'baik', 'bolauang', 'link', 'tunggulupabayar', 'hallo', 'agak',
            'tunggu', 'lupa', 'bayar', 'terima', 'kasih'
        ];

        // BPS Keywords to ensure relevance
        $bpsKeywords = [
            'bps', 'statistik', 'sensus', 'data', 'indikator', 'publikasi', 'inflasi', 'ekonomi', 
            'penduduk', 'kemiskinan', 'pdrb', 'ekspor', 'impor', 'survei', 'sakernas', 'susenas'
        ];
        
        foreach ($messages as $msg) {
            $msgLower = strtolower($msg);
            // Optional: prioritize messages that have BPS keywords
            $cleanedWords = str_word_count(strtolower(strip_tags($msg)), 1);
            foreach ($cleanedWords as $word) {
                if (strlen($word) > 3 && !in_array($word, $stopWords, true)) {
                    $wordsMap[$word] = ($wordsMap[$word] ?? 0) + 1;
                }
            }
        }
        
        arsort($wordsMap);
        $wordCloud = [];
        foreach (array_slice($wordsMap, 0, 15) as $word => $count) {
            $wordCloud[] = ['text' => $word, 'weight' => $count];
        }

        return response()->json([
            'clusters' => $clusters,
            'word_cloud' => $wordCloud
        ]);
    }

    public function runFaqClustering(Request $request): JsonResponse
    {
        $user = Auth::user();

        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $messageList = Chat::select(['message'])
            ->where('direction', 'inbound')
            ->where('message_type', 'text')
            ->when(! $user->isProvinsi(), fn ($q) => $q->where('wilayah', $user->wilayah))
            ->when($user->isProvinsi() && $wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                    $q->where(fn($wq) => $wq->where('wilayah', $wilayahFilter)
                        ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung'));
                } else {
                    $q->where('wilayah', $wilayahFilter);
                }
            })
            ->tap(fn ($q) => PeriodFilter::apply($q, $year, $month))
            ->orderByDesc('timestamp')
            ->limit(350)
            ->pluck('message')
            ->map(fn ($message) => trim((string) $message))
            ->filter(fn ($message) => $this->isMeaningfulQuestion($message))
            ->unique()
            ->take(200)
            ->values();

        $messages = $messageList->implode("\n- ");

        if (empty($messages)) {
            return response()->json(['success' => false, 'error' => 'Belum ada pesan untuk dianalisis.'], 422);
        }

        try {
            $prompt = "Berikut daftar pesan dari masyarakat kepada layanan PST BPS (Badan Pusat Statistik):\n- {$messages}\n\n"
                . "Tugas Anda adalah mengelompokkan pesan-pesan tersebut ke dalam maksimal 10 topik/cluster utama.\n\n"
                . "ATURAN KETAT:\n"
                . "1. HANYA buat cluster jika terdapat minimal 2 pesan yang memiliki maksud/konteks yang sama.\n"
                . "2. FILTER PERTANYAAN: HANYA masukkan pertanyaan yang RELEVAN dengan BPS dan layanan statistik.\n"
                . "3. DILARANG KERAS membuat cluster untuk:\n"
                . "   - Sapaan saja (Halo, P, Hai, Tes, Assalamualaikum, dll)\n"
                . "   - Pertanyaan umum yang tidak berhubungan dengan BPS/statistik/data\n"
                . "   - Chat pribadi atau obrolan casual\n"
                . "   - Pertanyaan yang tidak jelas maksudnya\n"
                . "4. WAJIB mengabaikan pesan yang tidak ada kaitannya dengan:\n"
                . "   - Data statistik, sensus, survei, indikator ekonomi/sosial\n"
                . "   - Publikasi, laporan, berita resmi statistik\n"
                . "   - Layanan BPS (konsultasi, janji temu, akses data)\n"
                . "   - Metodologi statistik, pengolahan data\n"
                . "5. NAMA CLUSTER WAJIB menggunakan pola: 'Pertanyaan Mengenai [Topik BPS]' atau 'Cara [Aksi terkait BPS]'.\n"
                . "6. Jika pesan berisi cara penggunaan layanan BPS, gunakan awalan 'Cara [Aksi]' (Contoh: 'Cara Unduh Data/Publikasi BPS').\n"
                . "7. JANGAN gunakan nama topik satu kata saja.\n"
                . "8. Untuk sampel pertanyaan, ambil maksimal 5 kalimat ASLI yang paling representatif.\n\n"
                . "Format respons HANYA berupa JSON array seperti contoh berikut, tanpa teks penjelasan tambahan:\n"
                . '[{"cluster":"Pertanyaan Mengenai Data Inflasi","frequency":8,"samples":["Berapa inflasi bulan ini?","Data inflasi Babel dimana?"]}]';

            $raw  = $this->aiManager->generateForUseCase('faq_clustering', $prompt);
            $json = $this->extractJson($raw);

            if (empty($json)) {
                \Log::warning('FAQ Clustering AI returned non-JSON response, using local fallback.', [
                    'raw_excerpt' => Str::limit((string) $raw, 500),
                ]);

                $json = $this->buildLocalFaqClusters($messageList);
            }

            if (empty($json)) {
                $json = $this->buildSimpleClusters($messageList);
            }

            if (empty($json)) {
                return response()->json(['success' => false, 'error' => 'Belum ditemukan minimal 2 pesan bertopik sama untuk dibuat cluster.'], 422);
            }

            // Simpan/gabungkan cluster — merge dengan existing, bukan delete all
            $now = now();
            $savedCount = 0;
            $updatedCount = 0;
            foreach ($json as $item) {
                // Filter ketat: Hanya simpan jika frekuensi >= 2
                $frequency = (int) ($item['frequency'] ?? 1);
                if ($frequency < 2) {
                    continue;
                }

                // Batasi sample questions maksimal 5 item
                $samples = $item['samples'] ?? [];
                if (count($samples) > 5) {
                    $samples = array_slice($samples, 0, 5);
                }

                $clusterName = $item['cluster'] ?? 'Umum';

                // Cari user_id dari wilayah terpilih
                $targetUserId = $user->id;
                if ($wilayahFilter) {
                    $targetUser = \App\Models\User::where('wilayah', $wilayahFilter)
                        ->orderByRaw("FIELD(role, 'admin_kabkota', 'koordinator_kabkota', 'admin_provinsi', 'koordinator_provinsi', 'petugas')")
                        ->first();
                    if ($targetUser) {
                        $targetUserId = $targetUser->id;
                    }
                } elseif (!$user->isProvinsi()) {
                    $primaryUser = \App\Models\User::where('wilayah', $user->wilayah)
                        ->orderByRaw("FIELD(role, 'admin_kabkota', 'koordinator_kabkota', 'petugas')")
                        ->first();
                    if ($primaryUser) {
                        $targetUserId = $primaryUser->id;
                    }
                }

                // Cek apakah sudah ada cluster dengan judul mirip untuk user ini
                $existing = FaqCluster::where('user_id', $targetUserId)
                    ->where('question_cluster', $clusterName)
                    ->first();

                if ($existing) {
                    // Gabungkan sample questions
                    $existingSamples = $existing->sample_questions ?? [];
                    $merged = array_values(array_unique(array_merge($existingSamples, $samples)));
                    $existing->update([
                        'frequency'       => max($existing->frequency, $frequency),
                        'sample_questions' => array_slice($merged, 0, 5),
                        'last_updated'    => $now,
                    ]);
                    $updatedCount++;
                } else {
                    FaqCluster::create([
                        'id'               => Str::uuid(),
                        'user_id'          => $targetUserId,
                        'question_cluster' => $clusterName,
                        'frequency'        => $frequency,
                        'sample_questions' => $samples,
                        'last_updated'     => $now,
                    ]);
                    $savedCount++;
                }
            }

            return response()->json(['success' => true, 'count' => count($json), 'saved_count' => $savedCount]);
        } catch (\Throwable $e) {
            \Log::error("FAQ Clustering Error: " . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Gagal menjalankan analisis: ' . $e->getMessage()], 500);
        }
    }

    public function handoverLogs(Request $request): JsonResponse
    {
        $user = Auth::user();
        ['year' => $year, 'month' => $month] = PeriodFilter::fromRequest($request);
        $wilayahFilter = $request->input('wilayah');

        $query = HandoverLog::query()
            ->when(! $user->isProvinsi(), fn ($q) => $q->whereHas('chat', fn($cq) => $cq->where('wilayah', $user->wilayah)))
            ->when($user->isProvinsi() && $wilayahFilter && $wilayahFilter !== 'Semua Wilayah', function ($q) use ($wilayahFilter) {
                $q->whereHas('chat', function($cq) use ($wilayahFilter) {
                    if ($wilayahFilter === 'BPS Provinsi Kepulauan Bangka Belitung') {
                        $cq->where(fn($wq) => $wq->where('wilayah', $wilayahFilter)
                            ->orWhere('wilayah', 'Provinsi Kepulauan Bangka Belitung'));
                    } else {
                        $cq->where('wilayah', $wilayahFilter);
                    }
                });
            });

        // Copy query for fallback
        $fallbackQuery = clone $query;

        $logs = (clone $query)
            ->tap(fn ($q) => PeriodFilter::apply($q, $year, $month, 'created_at'))
            ->select(['id', 'contact_number', 'reason', 'notified', 'created_at'])
            ->orderByDesc('created_at')
            ->paginate(20);

        // Jika kosong pada bulan ini, ambil data terbaru tanpa filter bulan (opsional, tapi bagus untuk UX)
        if ($logs->isEmpty()) {
            $logs = $fallbackQuery
                ->select(['id', 'contact_number', 'reason', 'notified', 'created_at'])
                ->orderByDesc('created_at')
                ->paginate(20);
        }

        return response()->json($logs);
    }

    private function isMeaningfulQuestion(string $message): bool
    {
        $text = Str::of($message)->lower()->squish()->toString();

        // Filter panjang minimal
        if (mb_strlen($text) < 5) {
            return false;
        }

        // Daftar kata/frasa yang diabaikan (sapaan, chat tidak bermakna)
        $ignored = [
            'p', 'ok', 'oke', 'tes', 'test', 'halo', 'hai', 'hello', 'hallo',
            'assalamualaikum', 'selamat pagi', 'selamat siang', 'waalaikumsalam',
            'selamat sore', 'selamat malam', 'terima kasih', 'makasih', 'thanks',
            'terimakasih', 'sip', 'siap', 'baik', 'ya', 'tidak', 'iya', 'ngga',
            'nggak', 'gak', 'ga', 'mantap', 'oke siap', 'siap pak', 'siap bu',
            'maaf', 'permisi', 'mohon maaf',
        ];

        if (in_array($text, $ignored, true)) {
            return false;
        }

        // Filter pesan yang terlalu pendek dan tidak mengandung kata kunci BPS
        if (mb_strlen($text) < 10) {
            // Jika pendek, harus mengandung kata kunci BPS minimal
            $hasKeyword = str_contains($text, 'data')
                || str_contains($text, 'bps')
                || str_contains($text, 'statistik')
                || str_contains($text, 'sensus')
                || str_contains($text, 'publikasi');
            
            if (!$hasKeyword) {
                return false;
            }
        }

        // Kata kunci relevan dengan BPS dan layanan
        $bpsKeywords = [
            'bps', 'statistik', 'sensus', 'data', 'indikator', 'publikasi',
            'laporan', 'survei', 'penduduk', 'ekonomi', 'inflasi', 'kemiskinan',
            'tenaga kerja', 'sakernas', 'susenas', 'pertanian', 'industri',
            'perdagangan', 'pdrb', 'produk domestik', 'ekspor', 'impor',
            'konsumsi', 'produksi', 'nilai tukar', 'kependudukan', 'demografi',
            'proyeksi', 'metadata', 'mikrodata', 'raw data', 'master file',
            'tabel', 'grafik', 'angka', 'persentase', 'jumlah penduduk',
            'berita resmi statistik', 'brs', 'unduh', 'download', 'akses data',
            'rilis', 'jadwal rilis', 'pelayanan', 'konsultasi', 'janji temu',
            'webmail', 'romawi', 'silika', 'dashboard', 'indeks',
            // Tambahan kata kunci umum
            'dokumen', 'persyaratan', 'syarat', 'form',
            'informasi', 'info',
            'layanan', 'pelayanan',
            'daftar', 'pendaftaran', 'registrasi',
            'website', 'web', 'situs',
            'email', 'wa', 'whatsapp',
            'nomor', 'telepon', 'kontak', 'hp',
            'alamat', 'lokasi', 'kantor', 'gedung',
            'jam', 'waktu', 'hari', 'tanggal', 'bulan', 'tahun',
            'surat', 'berkas',
            'hasil', 'laporan',
            'dokumen', 'ktp', 'kk',
        ];

        $hasRelevantKeyword = false;
        foreach ($bpsKeywords as $keyword) {
            if (str_contains($text, $keyword)) {
                $hasRelevantKeyword = true;
                break;
            }
        }

        // Cek apakah merupakan pertanyaan atau permintaan
        $isQuestion = str_contains($text, '?')
            // Kata tanya dasar
            || str_contains($text, 'apa')
            || str_contains($text, 'bagaimana')
            || str_contains($text, 'dimana')
            || str_contains($text, 'kapan')
            || str_contains($text, 'berapa')
            || str_contains($text, 'siapa')
            || str_contains($text, 'mengapa')
            || str_contains($text, 'kenapa')
            || str_contains($text, 'gimana')
            || str_contains($text, 'mana')
            // Permintaan / kebutuhan
            || str_contains($text, 'mohon')
            || str_contains($text, 'minta')
            || str_contains($text, 'butuh')
            || str_contains($text, 'perlu')
            || str_contains($text, 'bisa')
            || str_contains($text, 'boleh')
            || str_contains($text, 'cara')
            || str_contains($text, 'tolong')
            || str_contains($text, 'bantu')
            // Niat bertanya
            || str_contains($text, 'tanya')
            || str_contains($text, 'bertanya')
            || str_contains($text, 'mau')
            || str_contains($text, 'ingin')
            || str_contains($text, 'izin')
            // Informasi
            || str_contains($text, 'info')
            || str_contains($text, 'informasi');

        // Harus relevan dengan BPS DAN berupa pertanyaan/permintaan, 
        // ATAU panjang cukup (>= 15 karakter) dengan kata kunci BPS
        // ATAU panjang cukup (>= 25 karakter) tanpa kata kunci BPS tapi mengandung kata tanya
        return ($hasRelevantKeyword && $isQuestion) 
            || ($hasRelevantKeyword && mb_strlen($text) >= 15)
            || (!$hasRelevantKeyword && $isQuestion && mb_strlen($text) >= 25);
    }

    private function buildLocalFaqClusters($messages): array
    {
        $topics = [
            'Data Stunting'           => ['stunting', 'gizi buruk', 'balita pendek'],
            'Data Kemiskinan'         => ['miskin', 'kemiskinan', 'fakir', 'bansos'],
            'Data Inflasi'            => ['inflasi', 'harga', 'indeks harga'],
            'Data Pertanian dan Padi' => ['padi', 'pertanian', 'panen', 'gabah', 'lahan'],
            'Data Konsumsi Beras'     => ['beras', 'konsumsi beras'],
            'Data Penduduk'           => ['penduduk', 'populasi', 'kk', 'keluarga', 'jiwa'],
            'Data PDRB dan Ekonomi'   => ['pdrb', 'ekonomi', 'bisnis', 'usaha', 'perusahaan'],
            'Data Tenaga Kerja'       => ['tenaga kerja', 'pengangguran', 'pekerja', 'tpt', 'tpak'],
            'Data Pendidikan'         => ['pendidikan', 'sekolah', 'siswa', 'mahasiswa', 'universitas'],
            'Data Kesehatan'          => ['kesehatan', 'rumah sakit', 'stunting', 'gizi', 'imunisasi'],
            'Data Ekspor dan Impor'   => ['ekspor', 'impor', 'neraca'],
            'Cara Unduh Data BPS'     => ['unduh', 'download', 'simpan', 'link', 'url'],
            'Publikasi Statistik'     => ['publikasi', 'berita resmi', 'brs'],
            'Metodologi Statistik'    => ['metodologi', 'konsultasi', 'olah data', 'survei'],
            'Layanan Data Mikro'      => ['mikro', 'sakernas', 'susenas', 'raw data', 'mikrodata'],
            'Jadwal Rilis Data'       => ['rilis', 'jadwal rilis', 'kapan rilis'],
            'Janji Temu dengan Petugas' => ['janji', 'temu', 'datang', 'kantor', 'bertemu'],
            'DTSEN dan Bantuan Sosial' => ['dtsen', 'desil', 'bansos', 'pkh', 'kip', 'kemensos', 'verifikasi bps'],
        ];

        $clusters = [];
        foreach ($topics as $topic => $keywords) {
            $samples = collect($messages)
                ->filter(function ($message) use ($keywords) {
                    $text = Str::of($message)->lower()->toString();
                    foreach ($keywords as $keyword) {
                        if (str_contains($text, $keyword)) {
                            return true;
                        }
                    }
                    return false;
                })
                ->unique()
                ->values();

            $count = $samples->count();
            if ($count >= 1) {
                $clusters[] = [
                    'cluster' => 'Pertanyaan Mengenai ' . $topic,
                    'frequency' => $count,
                    'samples' => $samples->take(5)->all(),
                ];
            }
        }

        return $clusters;
    }


    private function buildSimpleClusters($messages): array
    {
        $samples = collect($messages)->unique()->values();
        if ($samples->count() < 2) {
            return [];
        }

        return [[
            'cluster' => 'Pertanyaan Mengenai Layanan BPS',
            'frequency' => $samples->count(),
            'samples' => $samples->take(5)->all(),
        ]];
    }

    private function extractJson(string $raw): array
    {
        // Bersihkan backtick markdown jika ada
        $cleaned = preg_replace('/```json?\s*/i', '', $raw);
        $cleaned = preg_replace('/```/', '', $cleaned);

        // Cari array JSON
        if (preg_match('/\[.*\]/s', $cleaned, $matches)) {
            $decoded = json_decode($matches[0], true);
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
