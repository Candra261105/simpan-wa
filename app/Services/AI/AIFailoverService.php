<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Wrapper failover AI dengan circuit breaker per provider.
 *
 * AIProviderManager sudah punya fallback berurutan berdasarkan prioritas.
 * Service ini menambahkan circuit breaker: provider yang gagal di-skip
 * selama cooldown (5 menit) agar request berikutnya tidak tertahan.
 */
class AIFailoverService
{
    private const PROVIDER_ORDER = ['groq', 'gemini', 'openrouter', 'deepseek', 'ollama'];

    private const CIRCUIT_COOLDOWN_SECONDS = 300;

    public function __construct(
        private readonly AIProviderManager $manager,
    ) {}

    /**
     * Generate jawaban dengan failover + circuit breaker.
     *
     * @return array{success: bool, provider?: string, response?: string, error?: string}
     */
    public function generate(string $prompt, array $options = []): array
    {
        $status    = $this->manager->getProviderStatus();
        $lastError = null;

        foreach (self::PROVIDER_ORDER as $provider) {
            if (! ($status[$provider]['enabled'] ?? false)) {
                continue;
            }

            $circuitKey = 'ai_circuit:' . $provider;

            if (Cache::has($circuitKey)) {
                Log::info("AIFailover: provider {$provider} dilewati (circuit breaker aktif)");
                continue;
            }

            try {
                $this->manager->setProvider($provider);
                $response = $this->manager->generate($prompt, $options);

                if ($response !== '') {
                    Cache::forget($circuitKey);

                    return [
                        'success'  => true,
                        'provider' => $provider,
                        'response' => $response,
                    ];
                }
            } catch (\Throwable $e) {
                $lastError = $e;
                Cache::put($circuitKey, true, self::CIRCUIT_COOLDOWN_SECONDS);
                Log::warning("AIFailover: provider {$provider} gagal, circuit breaker diaktifkan", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Fallback terakhir: biarkan AIProviderManager memilih otomatis.
        try {
            $this->manager->setProvider('auto');
            $response = $this->manager->generate($prompt, $options);

            if ($response !== '') {
                return [
                    'success'  => true,
                    'provider' => 'auto',
                    'response' => $response,
                ];
            }
        } catch (\Throwable $e) {
            $lastError = $e;
        } finally {
            $this->manager->setProvider('auto');
        }

        return [
            'success' => false,
            'error'   => $lastError?->getMessage() ?? 'Semua provider AI gagal',
        ];
    }

    /**
     * Alias kompatibilitas: chat dengan failover otomatis.
     */
    public function chatWithFailover(string $prompt, array $options = []): array
    {
        return $this->generate($prompt, $options);
    }

    /**
     * Reset circuit breaker untuk provider tertentu (aksi admin).
     */
    public function resetCircuit(string $provider): void
    {
        Cache::forget('ai_circuit:' . $provider);
        Log::info("AIFailover: circuit breaker direset untuk {$provider}");
    }
}
