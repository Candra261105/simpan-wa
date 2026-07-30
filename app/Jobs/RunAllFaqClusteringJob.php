<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\AI\AIProviderManager;
use App\Services\RepeatedQuestionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class RunAllFaqClusteringJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600; // 10 minutes timeout per job
    public int $tries = 2; // Retry once if failed

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     * 
     * Menjalankan FAQ clustering untuk semua admin provinsi dan koordinator provinsi
     * yang memiliki data pertanyaan di bulan berjalan.
     */
    public function handle(AIProviderManager $aiManager, RepeatedQuestionService $repeatedService): void
    {
        $year = now()->year;
        $month = now()->month;
        
        Log::info("RunAllFaqClusteringJob started for period: {$year}-{$month}");

        // Ambil semua user yang berhak melakukan clustering
        $users = User::where('status', 'aktif')
            ->whereIn('role', ['admin_provinsi', 'koordinator_provinsi'])
            ->get();

        $successCount = 0;
        $errorCount = 0;

        foreach ($users as $user) {
            try {
                Log::info("Running FAQ clustering for user: {$user->nama} ({$user->id})");

                // Ambil data pertanyaan berulang untuk user ini
                $data = $repeatedService->collectForUser($user, $year, $month, null);

                if (empty($data) || count($data) < 3) {
                    Log::info("Skipping user {$user->nama}: insufficient data (< 3 questions)");
                    continue;
                }

                // Format data untuk prompt
                $lines = [];
                foreach ($data as $item) {
                    $lines[] = "- {$item['question']} (frekuensi: {$item['frequency']})";
                }
                $questionsText = implode("\n", $lines);

                $prompt = <<<PROMPT
Kamu adalah AI yang expert dalam menganalisis dan mengelompokkan pertanyaan dari masyarakat untuk BPS (Badan Pusat Statistik).

Berikut adalah daftar pertanyaan berulang yang sering ditanyakan kepada BPS Kepulauan Bangka Belitung pada periode {$year}-{$month}:

{$questionsText}

Tugas kamu:
1. FILTER: Hanya kelompokkan pertanyaan yang RELEVAN dengan BPS dan layanan statistik.
2. ABAIKAN pertanyaan yang tidak berhubungan dengan:
   - Data statistik, sensus, survei, indikator ekonomi/sosial
   - Publikasi BPS, laporan statistik, berita resmi statistik
   - Layanan BPS (konsultasi, janji temu, akses data, metadata)
   - Metodologi statistik dan pengolahan data
3. WAJIB mengabaikan:
   - Sapaan kosong ("halo", "p", "hai", "tes")
   - Pertanyaan umum tidak terkait BPS
   - Chat pribadi atau obrolan casual
   - Pertanyaan tidak jelas tanpa konteks BPS
4. Kelompokkan pertanyaan yang SERUPA dan RELEVAN menjadi cluster-cluster FAQ.
5. Untuk setiap cluster, buat:
   - Judul cluster (ringkas, jelas, dengan pola: "Pertanyaan Mengenai [Topik BPS]" atau "Cara [Aksi]")
   - Jawaban standar yang mencakup semua variasi pertanyaan di cluster tersebut
   - Daftar sample pertanyaan (max 5 contoh terbaik dan representatif)
6. CRITICAL: Sample pertanyaan HARUS berupa pertanyaan dari masyarakat, BUKAN jawaban dari BPS.
   - ✅ BENAR: "Bagaimana cara daftar sensus?", "Dimana saya bisa lihat data inflasi?"
   - ❌ SALAH: "Terima kasih atas pertanyaannya", "Data dapat diakses di website kami"
7. Format output sebagai JSON array dengan struktur:
[
  {
    "question_cluster": "Pertanyaan Mengenai Data Inflasi",
    "suggested_answer": "Jawaban standar lengkap...",
    "sample_questions": ["contoh pertanyaan 1", "contoh pertanyaan 2", "contoh pertanyaan 3"]
  }
]

Output HANYA JSON array, tanpa teks tambahan apapun.
PROMPT;

                // Generate clusters menggunakan AI
                $response = $aiManager->generateForUseCase('faq_clustering', $prompt, [
                    'max_tokens' => 4096,
                    'temperature' => 0.3,
                ]);

                // Parse JSON response
                $jsonStart = strpos($response, '[');
                $jsonEnd = strrpos($response, ']');
                
                if ($jsonStart === false || $jsonEnd === false) {
                    throw new \Exception("Invalid JSON response from AI");
                }

                $jsonText = substr($response, $jsonStart, $jsonEnd - $jsonStart + 1);
                $clusters = json_decode($jsonText, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new \Exception("JSON parse error: " . json_last_error_msg());
                }

                // Simpan clusters ke database
                $savedCount = 0;
                foreach ($clusters as $cluster) {
                    if (!isset($cluster['question_cluster']) || !isset($cluster['suggested_answer'])) {
                        continue;
                    }

                    // Hitung frekuensi total dari sample questions
                    $frequency = 0;
                    $samples = $cluster['sample_questions'] ?? [];
                    
                    // Filter sample questions: pastikan hanya pertanyaan, bukan jawaban
                    $filteredSamples = [];
                    foreach ($samples as $sample) {
                        $sample = trim($sample);
                        
                        // Skip jika kosong
                        if (strlen($sample) < 5) {
                            continue;
                        }
                        
                        // Skip jika mengandung ciri-ciri jawaban BPS
                        $answerIndicators = [
                            'terima kasih',
                            'data dapat diakses',
                            'silakan kunjungi',
                            'informasi lebih lanjut',
                            'untuk informasi',
                            'website kami',
                            'hubungi kami',
                            'petugas kami',
                            'kami akan',
                            'mohon maaf',
                            'selamat',
                            'dengan hormat',
                        ];
                        
                        $isAnswer = false;
                        foreach ($answerIndicators as $indicator) {
                            if (stripos($sample, $indicator) !== false) {
                                $isAnswer = true;
                                break;
                            }
                        }
                        
                        if ($isAnswer) {
                            continue;
                        }
                        
                        // Hanya ambil yang terlihat seperti pertanyaan
                        $filteredSamples[] = $sample;
                    }
                    
                    // Batasi sample maksimal 5 item
                    if (count($filteredSamples) > 5) {
                        $filteredSamples = array_slice($filteredSamples, 0, 5);
                    }
                    
                    // Skip jika tidak ada sample yang valid
                    if (count($filteredSamples) === 0) {
                        continue;
                    }
                    
                    foreach ($filteredSamples as $sample) {
                        foreach ($data as $item) {
                            if (stripos($item['question'], $sample) !== false || 
                                stripos($sample, $item['question']) !== false) {
                                $frequency += $item['count'];
                            }
                        }
                    }

                    // Cari cluster yang sudah ada dengan judul mirip
                    $existing = \App\Models\FaqCluster::where('user_id', $user->id)
                        ->where('question_cluster', $cluster['question_cluster'])
                        ->first();

                    if ($existing) {
                        // Gabungkan sample questions lama + baru
                        $existingSamples = $existing->sample_questions ?? [];
                        $merged = array_values(array_unique(array_merge($existingSamples, $filteredSamples)));
                        $existing->update([
                            'frequency'       => max($existing->frequency, $frequency),
                            'sample_questions' => array_slice($merged, 0, 5),
                            'last_updated'    => now(),
                        ]);
                    } else {
                        \App\Models\FaqCluster::create([
                            'id'               => (string) \Illuminate\Support\Str::uuid(),
                            'user_id'          => $user->id,
                            'question_cluster' => $cluster['question_cluster'],
                            'frequency'        => $frequency,
                            'sample_questions' => $filteredSamples,
                            'last_updated'     => now(),
                        ]);
                    }

                    $savedCount++;
                }

                Log::info("FAQ clustering completed for {$user->nama}: {$savedCount} clusters saved");
                $successCount++;

            } catch (\Throwable $e) {
                Log::error("FAQ clustering failed for user {$user->nama} ({$user->id}): " . $e->getMessage(), [
                    'exception' => $e,
                    'trace' => $e->getTraceAsString()
                ]);
                $errorCount++;
            }
        }

        Log::info("RunAllFaqClusteringJob completed: {$successCount} success, {$errorCount} errors");
    }
}
