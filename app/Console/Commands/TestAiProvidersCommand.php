<?php

namespace App\Console\Commands;

use App\Models\ProviderApiKey;
use App\Services\AI\AIProviderManager;
use Illuminate\Console\Command;

class TestAiProvidersCommand extends Command
{
    protected $signature = 'ai:test-all
        {--key= : Test only specific provider key ID}
        {--provider= : Test only specific provider name (groq, openrouter, etc)}
        {--feature=sentiment : Feature to test: sentiment,faq,analysis,chatbot,customer_reply,all}
        {--model= : Override model to test with}';

    protected $description = 'Test semua AI provider keys dan model terhadap fitur-fitur utama';

    public function handle(AIProviderManager $ai): int
    {
        $query = ProviderApiKey::where('is_active', true)->where('status', 'valid');

        if ($keyId = $this->option('key')) {
            $query->where('id', $keyId);
        }
        if ($provider = $this->option('provider')) {
            $query->where('provider', $provider);
        }

        $keys = $query->orderBy('provider')->get();

        if ($keys->isEmpty()) {
            $this->error('Tidak ada API key aktif ditemukan.');
            return self::FAILURE;
        }

        $feature = $this->option('feature');
        $overrideModel = $this->option('model');

        $results = [];
        $passed = 0;
        $failed = 0;

        foreach ($keys->groupBy('provider') as $providerName => $providerKeys) {
            $this->newLine();
            $this->info("╔══════════════════════════════════════════════╗");
            $this->info("║  Provider: {$providerName} (" . $providerKeys->count() . " key(s))");
            $this->info("╚══════════════════════════════════════════════╝");

            foreach ($providerKeys as $key) {
                $modelLabel = $key->preferred_model ?: $overrideModel ?: 'default';
                $this->line("  Key: {$key->id} | model: {$modelLabel}");

                $testCases = $this->getTestCases($feature, $providerName, $overrideModel);

                foreach ($testCases as $testName => $testFn) {
                    $this->output->write("    → {$testName}... ");

                    $start = microtime(true);
                    try {
                        $response = $testFn($ai, $providerName, $key);
                        $elapsed = round((microtime(true) - $start) * 1000, 0);

                        $isSuccess = $response['success'] ?? false;
                        $errorMsg = $response['error'] ?? $response['preview'] ?? 'Unknown error';

                        if ($isSuccess) {
                            $this->output->write("<fg=green>✓ OK</> ({$elapsed}ms)");
                            if (!empty($response['preview'])) {
                                $this->line(" <fg=gray>" . $response['preview'] . "</>");
                            } else {
                                $this->line("");
                            }
                            $passed++;
                        } else {
                            $this->output->write("<fg=red>✗ FAIL</> ({$elapsed}ms)");
                            $this->line(" <fg=yellow>{$errorMsg}</>");
                            $failed++;
                        }

                        $results[] = [
                            'provider' => $providerName,
                            'key' => $key->id,
                            'model' => $modelLabel,
                            'test' => $testName,
                            'status' => $isSuccess ? 'OK' : 'FAIL',
                            'ms' => $elapsed,
                            'info' => $isSuccess ? ($response['preview'] ?? '') : ($response['error'] ?? ''),
                        ];
                    } catch (\Throwable $e) {
                        $elapsed = round((microtime(true) - $start) * 1000, 0);
                        $this->output->write("<fg=red>✗ ERROR</> ({$elapsed}ms)");
                        $this->line(" <fg=yellow>{$e->getMessage()}</>");
                        $failed++;
                        $results[] = [
                            'provider' => $providerName,
                            'key' => $key->id,
                            'model' => $modelLabel,
                            'test' => $testName,
                            'status' => 'ERROR',
                            'ms' => $elapsed,
                            'info' => $e->getMessage(),
                        ];
                    }

                    usleep(200000);
                }
            }
        }

        $this->newLine(2);
        $total = $passed + $failed;
        $this->info(str_repeat('═', 60));
        $this->line("  Total: {$total}  |  <fg=green>✓ Passed: {$passed}</>  |  <fg=red>✗ Failed: {$failed}</>");
        $this->info(str_repeat('═', 60));

        $this->newLine();
        $this->info("📊 Rangkuman per Provider:");
        foreach (collect($results)->groupBy('provider') as $prov => $tests) {
            $ok = collect($tests)->where('status', 'OK')->count();
            $fail = collect($tests)->whereIn('status', ['FAIL', 'ERROR'])->count();
            $status = $fail === 0 ? 'OK' : 'ISSUES';
            $total = $ok + $fail;
            $this->line("  [{$status}] {$prov}: {$ok}/{$total} OK");
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function getTestCases(string $feature, string $provider, ?string $model): array
    {
        $opts = [];
        if ($model) {
            $opts['model'] = $model;
        }

        $tests = [];

        if ($feature === 'sentiment' || $feature === 'all') {
            $tests['sentiment'] = function (AIProviderManager $ai) use ($opts) {
                $text = 'Pelayanan BPS sangat membantu dan cepat, terima kasih!';
                $result = $ai->analyzeSentiment($text);
                $valid = in_array($result, ['positif', 'netral', 'negatif'], true);
                return ['success' => $valid, 'preview' => "sentimen = {$result}"];
            };
        }

        if ($feature === 'analysis' || $feature === 'all') {
            $tests['analysis'] = function (AIProviderManager $ai) use ($opts) {
                $prompt = 'Buat analisis singkat 3 kalimat tentang kualitas layanan BPS berdasarkan data yang ada.';
                $result = $ai->generateForUseCase('analysis', $prompt, $opts);
                $isFallback = str_contains($result, 'Analisis AI sementara tidak tersedia');
                $valid = strlen($result) > 20 && !$isFallback;
                if ($isFallback) {
                    return ['success' => false, 'error' => 'Returned fallback message (AI unavailable)'];
                }
                return ['success' => $valid, 'preview' => substr($result, 0, 100)];
            };
        }

        if ($feature === 'customer_reply' || $feature === 'all') {
            $tests['customer_reply'] = function (AIProviderManager $ai) use ($opts) {
                $prompt = 'Seorang warga bertanya: "Kapan jam buka layanan BPS?" Buat jawaban ramah maksimal 3 kalimat.';
                $result = $ai->generateForUseCase('customer_reply', $prompt, $opts);
                $isFallback = str_contains($result, 'Terima kasih, pesan Anda sudah kami terima');
                $valid = strlen($result) > 20 && !$isFallback;
                if ($isFallback) {
                    return ['success' => false, 'error' => 'Returned fallback message (AI unavailable)'];
                }
                return ['success' => $valid, 'preview' => substr($result, 0, 100)];
            };
        }

        if ($feature === 'chatbot' || $feature === 'all') {
            $tests['chatbot'] = function (AIProviderManager $ai) use ($opts) {
                $prompt = 'Berapa total chat yang masuk minggu ini? (jawab dengan simulasi singkat)';
                $result = $ai->generateForUseCase('chatbot', $prompt, $opts);
                $isFallback = str_contains($result, '[FALLBACK]');
                $valid = strlen($result) > 10 && !$isFallback;
                if ($isFallback) {
                    return ['success' => false, 'error' => 'Returned fallback message (AI unavailable)'];
                }
                return ['success' => $valid, 'preview' => substr($result, 0, 100)];
            };
        }

        if ($feature === 'faq' || $feature === 'all') {
            $tests['faq_clustering'] = function (AIProviderManager $ai) use ($opts) {
                $questions = [
                    'Kapan jam buka BPS?', 'Jam berapa BPS buka?', 'BPS buka jam berapa?',
                    'Dimana alamat BPS?', 'Lokasi BPS dimana?',
                    'Cara daftar survei', 'Pendaftaran survei bagaimana',
                ];
                $prompt = "Kelompokkan pertanyaan-pertanyaan berikut ke dalam cluster FAQ. Return ONLY a valid JSON array, no other text:\n\n"
                    . implode("\n", $questions)
                    . "\n\nFormat: [{\"topic\": \"...\", \"keywords\": [\"...\"], \"count\": N}]";
                $result = $ai->generateForUseCase('faq_clustering', $prompt, $opts + ['max_tokens' => 2048, 'temperature' => 0.3]);

                $isFallback = $result === '[]';
                if ($isFallback) {
                    return ['success' => false, 'error' => 'Returned empty fallback'];
                }

                $result = trim($result);
                $result = preg_replace('/^```(?:json)?\s*/i', '', $result);
                $result = preg_replace('/\s*```$/', '', $result);

                $decoded = json_decode($result, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    $topics = collect($decoded)->pluck('topic')->implode(', ');
                    return ['success' => true, 'preview' => count($decoded) . " cluster(s): {$topics}"];
                }

                $jsonStart = strpos($result, '[');
                if ($jsonStart !== false) {
                    $decoded = json_decode(substr($result, $jsonStart), true);
                    if (is_array($decoded) && count($decoded) > 0) {
                        $topics = collect($decoded)->pluck('topic')->implode(', ');
                        return ['success' => true, 'preview' => count($decoded) . " cluster(s): {$topics}"];
                    }
                }

                return ['success' => false, 'preview' => 'Could not parse JSON: ' . substr($result, 0, 120)];
            };
        }

        return $tests;
    }
}
