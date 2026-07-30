<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProviderApiKey;
use App\Services\AI\AIProviderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * AI Provider Controller - Manage multiple AI providers
 * Handles provider health checks, model listing, and configuration
 */
class AIController extends Controller
{
    public function __construct(
        private readonly AIProviderManager $aiManager,
    ) {}

    public function status(): JsonResponse
    {
        $user = request()->user();
        $this->recoverFailedKeys($user?->wilayah);

        $allKeys = \App\Models\ProviderApiKey::where('is_active', true)
            ->when($user, fn($q) => $q->forWilayah($user->wilayah))
            ->orderBy('priority')
            ->latest('last_checked_at')
            ->get()
            ->groupBy('provider');

        $results = [];

        foreach ($allKeys as $name => $keys) {
            $anyValid = $keys->contains(fn($k) => $k->status === 'valid');
            $anyError = $keys->contains(fn($k) => in_array($k->status, ['error', 'exhausted', 'rate_limited'], true));
            $firstError = $keys->first(fn($k) => $k->status_message);

            $results[$name] = [
                'status' => $anyValid ? 'ok' : ($anyError ? 'error' : 'disabled'),
                'configured' => true,
                'available' => $anyValid,
                'total_keys' => $keys->count(),
                'valid_keys' => $keys->where('status', 'valid')->count(),
                'model' => $keys->first()?->preferred_model ?: 'auto',
                'label' => $this->providerLabel($name),
                'status_message' => $firstError?->status_message,
            ];

            // Run provider health check only if there are valid keys (AIProviderManager loaded it)
            if ($anyValid) {
                $provider = $this->aiManager->getProvider($name);
                if ($provider) {
                    try {
                        $health = $provider->healthCheck();
                        $results[$name]['response_time'] = $health['response_time'] ?? null;
                        $results[$name]['model'] = $health['model'] ?? $results[$name]['model'];
                    } catch (\Throwable $e) {
                        $results[$name]['status'] = 'error';
                        $results[$name]['available'] = false;
                        $results[$name]['status_message'] = $this->summarizeError($e->getMessage());
                        // Don't overwrite other keys' status — just this provider's display
                    }
                }
            }
        }

        // Also include providers from AIProviderManager that have no DB keys (env-only)
        foreach ($this->aiManager->getProviders() as $name) {
            if (!isset($results[$name])) {
                $provider = $this->aiManager->getProvider($name);
                if ($provider) {
                    try {
                        $health = $provider->healthCheck();
                        $isOk = ($health['status'] ?? '') === 'ok';
                        $results[$name] = array_merge($health, [
                            'configured' => true,
                            'available' => $isOk && $provider->isAvailable(),
                        ]);
                    } catch (\Throwable $e) {
                        $results[$name] = [
                            'status' => 'error',
                            'error' => $e->getMessage(),
                            'configured' => true,
                            'available' => false,
                        ];
                    }
                }
            }
        }

        return response()->json([
            'success' => true,
            'data' => $results,
            'active_provider' => config('ai.provider', 'ollama'),
            'fallback_enabled' => !empty(config('ai.fallback_priority', [])),
        ]);
    }

    private function providerLabel(string $name): string
    {
        return match ($name) {
            'groq' => 'Groq',
            'gemini' => 'Google Gemini',
            'openrouter' => 'OpenRouter',
            'deepseek' => 'DeepSeek',
            'nvidia' => 'NVIDIA',
            'ollama' => 'Ollama (Local)',
            default => ucfirst($name),
        };
    }

    private function recoverFailedKeys(?string $wilayah = null): void
    {
        $cooldownMinutes = (int) config('ai.recovery_cooldown', 5);

        $failedKeys = \App\Models\ProviderApiKey::where('is_active', true)
            ->when($wilayah, fn($q) => $q->forWilayah($wilayah))
            ->whereIn('status', ['error', 'exhausted', 'rate_limited'])
            ->where(function ($q) use ($cooldownMinutes) {
                $q->whereNull('last_checked_at')
                  ->orWhere('last_checked_at', '<=', now()->subMinutes($cooldownMinutes));
            })
            ->get();

        if ($failedKeys->isEmpty()) {
            return;
        }

        Log::info('Auto-recovery: rechecking ' . $failedKeys->count() . ' failed key(s)');

        $builtIn = ['groq', 'gemini', 'openrouter', 'deepseek'];

        foreach ($failedKeys as $key) {
            try {
                $apiKey = $this->decryptKey($key);
                if ($apiKey === null) {
                    continue;
                }

                if (in_array($key->provider, $builtIn, true)) {
                    $this->recoverWithChatTest($key, $apiKey);
                } else {
                    $this->recoverWithModelsTest($key, $apiKey);
                }
            } catch (\Throwable $e) {
                Log::debug("Auto-recovery: {$key->provider} still failing", ['error' => $e->getMessage()]);
                try {
                    $key->update(['last_checked_at' => now()]);
                } catch (\Throwable) {}
            }
        }
    }

    private function recoverWithChatTest(ProviderApiKey $key, string $decryptedKey): void
    {
        try {
            $model = $key->preferred_model ?: $this->defaultModel($key->provider);

            // Audio models (whisper) — test via models endpoint instead
            if (str_contains($model, 'whisper')) {
                $this->recoverAudioModel($key, $decryptedKey, $model);
                return;
            }

            $start = hrtime(true);
            $response = Http::timeout(12)
                ->withToken($decryptedKey)
                ->post($this->getBaseUrl($key->provider) . '/chat/completions', [
                    'model' => $model,
                    'messages' => [['role' => 'user', 'content' => 'Hi']],
                    'max_tokens' => 5,
                ]);
            $elapsed = (int) ((hrtime(true) - $start) / 1_000_000);

            if ($response->successful()) {
                $key->update([
                    'status' => 'valid',
                    'status_message' => null,
                    'last_checked_at' => now(),
                    'response_time_ms' => $elapsed,
                ]);
                Log::info("Auto-recovery: {$key->provider} key recovered via chat test ({$elapsed}ms)");
            } else {
                $body = $response->body();
                Log::info("Auto-recovery: {$key->provider} still failing (HTTP {$response->status()})");
                $key->update([
                    'last_checked_at' => now(),
                    'status_message' => $this->summarizeError($body),
                ]);
            }
        } catch (\Throwable $e) {
            Log::info("Auto-recovery: {$key->provider} chat test failed", ['error' => $e->getMessage()]);
            $key->update(['last_checked_at' => now()]);
        }
    }

    private function recoverAudioModel(ProviderApiKey $key, string $decryptedKey, string $model): void
    {
        try {
            $start = hrtime(true);
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($decryptedKey)
                ->get($this->getBaseUrl($key->provider) . '/models');
            $elapsed = (int) ((hrtime(true) - $start) / 1_000_000);

            if ($response->successful()) {
                $data = $response->json();
                $models = $data['data'] ?? $data['models'] ?? [];
                $hasWhisper = collect($models)->contains(fn($m) => str_contains($m['id'] ?? $m['name'] ?? '', 'whisper'));

                $key->update([
                    'status' => 'valid',
                    'status_message' => $hasWhisper
                        ? 'Model transkripsi audio (' . $model . ')'
                        : 'Hanya untuk transkripsi audio — model ' . $model . ' tidak ditemukan di endpoint models',
                    'last_checked_at' => now(),
                    'response_time_ms' => $elapsed,
                ]);
                Log::info("Auto-recovery: {$key->provider} audio key recovered ({$elapsed}ms)");
            } else {
                $key->update([
                    'last_checked_at' => now(),
                    'status_message' => 'Gagal verifikasi: HTTP ' . $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::info("Auto-recovery: {$key->provider} audio test failed", ['error' => $e->getMessage()]);
            $key->update(['last_checked_at' => now()]);
        }
    }

    private function recoverWithModelsTest(ProviderApiKey $key, string $decryptedKey): void
    {
        $baseUrl = config("ai.{$key->provider}.base_url", '');
        if (empty($baseUrl)) {
            $providerRow = \Illuminate\Support\Facades\DB::table('ai_providers')
                ->where('slug', $key->provider)
                ->value('base_url');
            $baseUrl = $providerRow ? rtrim($providerRow, '/') : '';
        }

        if (empty($baseUrl)) {
            $key->update(['last_checked_at' => now()]);
            return;
        }

        try {
            $start = hrtime(true);
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($decryptedKey)
                ->get($baseUrl . '/models');
            $elapsed = (int) ((hrtime(true) - $start) / 1_000_000);

            if ($response->successful()) {
                $key->update([
                    'status' => 'valid',
                    'status_message' => null,
                    'last_checked_at' => now(),
                    'response_time_ms' => $elapsed,
                ]);
                Log::info("Auto-recovery: {$key->provider} key recovered via models endpoint ({$elapsed}ms)");
            } else {
                $key->update(['last_checked_at' => now()]);
            }
        } catch (\Throwable $e) {
            $key->update(['last_checked_at' => now()]);
        }
    }

    private function decryptKey(ProviderApiKey $key): ?string
    {
        if (!empty($key->encrypted_key)) {
            try {
                return \Illuminate\Support\Facades\Crypt::decryptString($key->encrypted_key);
            } catch (\Throwable) {}
        }
        if (!empty($key->api_key_encrypted)) {
            try {
                return \Illuminate\Support\Facades\Crypt::decryptString($key->api_key_encrypted);
            } catch (\Throwable) {}
        }
        return null;
    }

    private function getBaseUrl(string $provider): string
    {
        return match ($provider) {
            'groq' => 'https://api.groq.com/openai/v1',
            'gemini' => 'https://generativelanguage.googleapis.com/v1beta',
            'openrouter' => 'https://openrouter.ai/api/v1',
            'deepseek' => 'https://api.deepseek.com/v1',
            'nvidia' => 'https://integrate.api.nvidia.com/v1',
            default => config("ai.{$provider}.base_url", ''),
        };
    }

    private function summarizeError(string $error): string
    {
        if (str_contains($error, 'Insufficient Balance')) {
            return 'Saldo tidak mencukupi';
        }
        if (str_contains($error, '429') || str_contains($error, 'Too Many Requests')) {
            return 'Rate limit tercapai';
        }
        if (str_contains($error, '401') || str_contains($error, 'unauthorized') || str_contains($error, 'Unauthorized')) {
            return 'API Key tidak valid';
        }
        if (str_contains($error, '403') || str_contains($error, 'Forbidden')) {
            return 'Akses ditolak';
        }
        if (str_contains($error, '404') || str_contains($error, 'Not Found')) {
            return 'Model/endpoint tidak ditemukan';
        }

        $clean = preg_replace('/\{.*\}/s', '', $error);
        $clean = preg_replace('/Bearer\s+[A-Za-z0-9_\-.]+/i', 'Bearer ***', $clean);

        return mb_substr(trim($clean), 0, 120);
    }

    /**
     * Get available models for a specific provider
     * 
     * @param string $provider
     * @return JsonResponse
     */
    public function models(string $provider): JsonResponse
    {
        try {
            $providerInstance = $this->aiManager->getProvider($provider);

            if ($providerInstance === null) {
                return response()->json([
                    'success' => false,
                    'error' => "Provider '{$provider}' not found or not configured",
                ], 404);
            }

            $models = $providerInstance->getAvailableModels();

            return response()->json([
                'success' => true,
                'provider' => $provider,
                'data' => $models,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get current AI configuration
     * 
     * @return JsonResponse
     */
    public function config(): JsonResponse
    {
        $sessionOverrides = session('ai_use_case_overrides', []);
        $useCaseProviders = [];
        foreach (config('ai.use_cases', []) as $useCase => $provider) {
            $useCaseProviders[$useCase] = $sessionOverrides[$useCase] ?? $provider;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'default_provider' => config('ai.provider', 'ollama'),
                'fallback_enabled' => !empty(config('ai.fallback_priority', [])),
                'fallback_priority' => config('ai.fallback_priority', []),
                'use_cases' => $useCaseProviders,
                'session_overrides' => $sessionOverrides,
                'providers' => [
                    'ollama' => [
                        'configured' => !empty(config('ai.ollama.base_url')),
                        'model' => config('ai.ollama.model', 'llama3.2:3b'),
                    ],
                    'groq' => [
                        'configured' => !empty(config('ai.groq.api_key')),
                        'model' => config('ai.groq.model', 'llama-3.3-70b-versatile'),
                    ],
                    'gemini' => [
                        'configured' => !empty(config('ai.gemini.api_key')),
                        'model' => config('ai.gemini.model', 'gemini-1.5-flash'),
                    ],
                    'openrouter' => [
                        'configured' => !empty(config('ai.openrouter.api_key')),
                        'model' => config('ai.openrouter.model', 'openai/gpt-4o-mini'),
                    ],
                    'deepseek' => [
                        'configured' => !empty(config('ai.deepseek.api_key')),
                        'model' => config('ai.deepseek.model', 'deepseek-chat'),
                    ],
                ],
            ],
        ]);
    }

    /**
     * Update AI configuration (store in session for this session)
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function updateConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'use_case' => 'required|array',
            'use_case.*' => 'string|in:auto,' . implode(',', $this->aiManager->getProviders()),
        ]);

        $useCase = $validated['use_case'];
        
        // Store per-use-case provider preferences in session
        $currentOverrides = session('ai_use_case_overrides', []);
        foreach ($useCase as $key => $provider) {
            $currentOverrides[$key] = $provider;
        }
        session(['ai_use_case_overrides' => $currentOverrides]);

        Log::info('AI config updated via UI', [
            'user' => $request->user()?->id,
            'use_case_overrides' => $useCase,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Konfigurasi AI berhasil diperbarui',
            'data' => [
                'default_provider' => config('ai.provider', 'ollama'),
                'use_cases' => config('ai.use_cases', []),
                'session_overrides' => session('ai_use_case_overrides', []),
            ],
        ]);
    }
}
