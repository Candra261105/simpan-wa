<?php

namespace App\Console\Commands;

use App\Jobs\RunAllFaqClusteringJob;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Command untuk menjalankan FAQ Clustering secara manual.
 * Tidak memerlukan queue worker atau scheduler.
 * 
 * Penggunaan:
 *   php artisan faq:cluster
 *   php artisan faq:cluster --force
 */
class RunFaqClusteringNow extends Command
{
    protected $signature = 'faq:cluster {--force : Lewati validasi data minimal}';
    protected $description = 'Jalankan FAQ Clustering untuk mengelompokkan pertanyaan berulang';

    public function handle(): int
    {
        $this->info('Memulai FAQ Clustering...');
        
        // Validasi: pastikan ada data chat
        if (!$this->option('force')) {
            $chatCount = \App\Models\Chat::where('direction', 'inbound')
                ->where('message_type', 'text')
                ->count();
            
            if ($chatCount < 10) {
                $this->warn("Data chat terlalu sedikit ({$chatCount}). Gunakan --force jika tetap ingin menjalankan.");
                return self::FAILURE;
            }
        }

        try {
            $aiManager = app(\App\Services\AI\AIProviderManager::class);
            $repeatedService = app(\App\Services\RepeatedQuestionService::class);
            
            $year = now()->year;
            $month = now()->month;
            
            // Ambil semua user yang berhak melakukan clustering
            $users = User::where('status', 'aktif')
                ->whereIn('role', ['admin_provinsi', 'koordinator_provinsi'])
                ->get();

            $successCount = 0;
            $errorCount = 0;

            foreach ($users as $user) {
                $this->line("Processing: {$user->nama}");
                
                try {
                    // Ambil data pertanyaan berulang untuk user ini
                    $data = $repeatedService->collectForUser($user, $year, $month, null);

                    if (empty($data) || count($data) < 3) {
                        $this->line("  ⏭️ Skip (data kurang dari 3 pertanyaan)");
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
6. Format output sebagai JSON array dengan struktur:
[
  {
    "question_cluster": "Pertanyaan Mengenai Data Inflasi",
    "suggested_answer": "Jawaban standar lengkap...",
    "sample_questions": ["contoh 1", "contoh 2", "contoh 3"]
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
                        $this->warn("  ❌ Invalid JSON response");
                        continue;
                    }

                    $jsonText = substr($response, $jsonStart, $jsonEnd - $jsonStart + 1);
                    $clusters = json_decode($jsonText, true);

                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $this->warn("  ❌ JSON parse error: " . json_last_error_msg());
                        continue;
                    }

                    // Simpan clusters ke database
                    $savedCount = 0;
                    foreach ($clusters as $cluster) {
                        if (!isset($cluster['question_cluster'])) {
                            continue;
                        }

                        // Ambil sample questions
                        $samples = $cluster['sample_questions'] ?? [];
                        if (count($samples) > 5) {
                            $samples = array_slice($samples, 0, 5);
                        }

                        // Hitung frekuensi total
                        $frequency = $cluster['frequency'] ?? count($samples) * 2;

                        // Cari cluster yang sudah ada dengan judul mirip
                        $existing = \App\Models\FaqCluster::where('user_id', $user->id)
                            ->where('question_cluster', $cluster['question_cluster'])
                            ->first();

                        if ($existing) {
                            $existingSamples = $existing->sample_questions ?? [];
                            $merged = array_values(array_unique(array_merge($existingSamples, $samples)));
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
                                'sample_questions' => $samples,
                                'last_updated'     => now(),
                            ]);
                        }

                        $savedCount++;
                    }

                    $this->info("  ✅ {$savedCount} cluster disimpan");
                    $successCount++;

                } catch (\Throwable $e) {
                    $this->error("  ❌ Gagal: " . $e->getMessage());
                    $errorCount++;
                }
            }

            $this->info("✅ FAQ Clustering selesai! Success: {$successCount}, Errors: {$errorCount}");
            return self::SUCCESS;
            
        } catch (\Throwable $e) {
            $this->error('❌ Gagal menjalankan FAQ Clustering: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}