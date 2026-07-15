<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\ProviderApiKey;
use App\Services\AI\AIProviderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SmartApiKeyController extends Controller
{
    private const PROVIDERS = [
        'openrouter' => [
            'label' => 'OpenRouter',
            'endpoint' => 'https://openrouter.ai/api/v1/models',
            'auth' => 'bearer',
        ],
        'anthropic' => [
            'label' => 'Anthropic',
            'endpoint' => 'https://api.anthropic.com/v1/models',
            'auth' => 'anthropic',
        ],
        'groq' => [
            'label' => 'Groq',
            'endpoint' => 'https://api.groq.com/openai/v1/models',
            'auth' => 'bearer',
        ],
        'openai' => [
            'label' => 'OpenAI',
            'endpoint' => 'https://api.openai.com/v1/models',
            'auth' => 'bearer',
        ],
        'deepseek' => [
            'label' => 'DeepSeek',
            'endpoint' => 'https://api.deepseek.com/v1/models',
            'auth' => 'bearer',
        ],
        'nvidia' => [
            'label' => 'NVIDIA',
            'endpoint' => 'https://integrate.api.nvidia.com/v1/models',
            'auth' => 'bearer',
        ],
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $keys = ProviderApiKey::query()
            ->when($user, fn($q) => $q->forWilayah($user->wilayah))
            ->withCount('models')
            ->orderBy('created_at', 'desc')
            ->get();

        $data = $keys->map(function (ProviderApiKey $key) {
            $arr = $key->toArray();

            $arr['token_percent'] = 0;
            if ($key->monthly_token_limit && $key->monthly_token_limit > 0) {
                $arr['token_percent'] = min(100, (int) round($key->tokens_used / $key->monthly_token_limit * 100));
            }

            $computedStatus = $key->status;
            if (!$key->is_active) {
                $computedStatus = 'disabled';
            } elseif ($key->monthly_token_limit > 0 && $key->tokens_used >= $key->monthly_token_limit) {
                $computedStatus = 'exhausted';
            } elseif ($key->status === 'pending') {
                $computedStatus = 'pending';
            } elseif ($key->status === 'error' && $key->status_message && str_contains(mb_strtolower($key->status_message), 'rate limit')) {
                $computedStatus = 'rate_limited';
            }

            return $arr;
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function update(string $id, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preferred_model' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'min:12', 'max:4096'],
        ]);

        $key = ProviderApiKey::when($request->user(), fn($q) => $q->forWilayah($request->user()->wilayah))->findOrFail($id);

        if (!empty($validated['api_key'])) {
            $key->api_key_encrypted = Crypt::encryptString($validated['api_key']);
            $key->encrypted_key = Crypt::encryptString($validated['api_key']);
            $key->status = 'valid';
            $key->last_checked_at = now();
        }

        if (array_key_exists('preferred_model', $validated)) {
            $key->preferred_model = $validated['preferred_model'];
        }

        $key->save();

        if ($key->provider) {
            $this->autoRouteAllUseCases($key->provider);
        }

        $this->applyKeyToRuntimeConfig($key->fresh());

        return response()->json(['success' => true, 'data' => $key->fresh()->loadCount('models')]);
    }

    public function toggleActive(string $id, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => 'required|boolean',
        ]);

        $key = ProviderApiKey::when($request->user(), fn($q) => $q->forWilayah($request->user()->wilayah))->findOrFail($id);
        $key->is_active = $validated['is_active'];
        $key->save();

        return response()->json([
            'success' => true,
            'data' => $key->fresh()->loadCount('models'),
            'message' => $validated['is_active'] ? 'API Key diaktifkan' : 'API Key dinonaktifkan',
        ]);
    }

    public function destroy(string $id, Request $request): JsonResponse
    {
        $key = ProviderApiKey::when($request->user(), fn($q) => $q->forWilayah($request->user()->wilayah))
            ->findOrFail($id);

        DB::transaction(function () use ($key) {
            // Delete associated models first
            $key->models()->delete();
            // Delete the key
            $key->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'API Key and associated models deleted successfully.',
        ]);
    }

    public function detectAndSave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => ['required', 'string', 'min:12', 'max:4096'],
        ]);

        $apiKey = trim($validated['api_key']);
        $candidates = $this->detectCandidates($apiKey);

        if ($candidates === []) {
            return response()->json([
                'success' => false,
                'error' => 'Unknown API Key prefix. Provider could not be detected.',
            ], 422);
        }

        $lastError = 'Invalid API Key. Validation failed.';

        foreach ($candidates as $provider) {
            try {
                $models = $this->fetchModels($provider, $apiKey);

                if ($models === []) {
                    $lastError = 'Provider detected, but no models were returned.';
                    continue;
                }

                $saved = $this->saveProviderAndModels($provider, $apiKey, $models, $request->user()?->id, $request->user()?->wilayah);
                if (!empty($saved['key'])) {
                    $this->applyKeyToRuntimeConfig($saved['key']);
                }

                Log::info('Smart API key connected', [
                    'user_id' => $request->user()?->id,
                    'provider' => $provider,
                    'models_count' => $saved['models_count'],
                ]);

                // ⭐ AUTO-ROUTE: Set all use cases to this provider
                $this->autoRouteAllUseCases($provider);

                return response()->json([
                    'success' => true,
                    'provider' => $provider,
                    'provider_label' => self::PROVIDERS[$provider]['label'] ?? $provider,
                    'models_count' => $saved['models_count'],
                    'message' => "Successfully connected to " . (self::PROVIDERS[$provider]['label'] ?? $provider) . "! {$saved['models_count']} models loaded.",
                    'auto_routed' => true,  // Indicate that all use cases were set to this provider
                ]);
            } catch (ValidationException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();

                Log::warning('Smart API key validation failed for provider candidate', [
                    'user_id' => $request->user()?->id,
                    'provider' => $provider,
                    'error' => $this->safeError($lastError),
                ]);
            }
        }

        $allProviderLabels = collect(self::PROVIDERS)->pluck('label')->implode(', ');

        return response()->json([
            'success' => false,
            'error' => $this->isAuthError($lastError)
                ? "Key tidak dikenali oleh provider mana pun ({$allProviderLabels})."
                : $this->safeError($lastError),
        ], 422);
    }

    public function saveManual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'prefix' => ['required', 'string', 'alpha_dash', 'max:50'],
            'base_url' => ['required', 'url', 'max:255'],
            'api_key' => ['required', 'string', 'max:4096'],
            'model_id' => ['nullable', 'string', 'max:255'],
        ]);

        $provider = $validated['prefix'];
        $apiKey = $validated['api_key'];
        $baseUrl = rtrim($validated['base_url'], '/');
        
        // Ensure /v1 if missing? Maybe user already provided it as requested.
        
        $models = [];
        
        try {
            // Attempt to fetch models from /models endpoint
            $requestObj = Http::timeout(20)->acceptJson()->withToken($apiKey);
            $response = $requestObj->get($baseUrl . '/models');
            
            if ($response->successful()) {
                $data = $response->json();
                $modelsData = $data['data'] ?? $data['models'] ?? [];
                if (is_array($modelsData) && !empty($modelsData)) {
                    $models = $this->normalizeModels($provider, $modelsData);
                }
            }
            
            // If no models found or endpoint failed, use provided model_id
            if (empty($models) && !empty($validated['model_id'])) {
                $models[] = [
                    'provider' => $provider,
                    'model_id' => $validated['model_id'],
                    'name' => $validated['model_id'],
                    'context_length' => null,
                    'metadata' => [],
                ];
            }
            
            if (empty($models)) {
                return response()->json([
                    'success' => false,
                    'error' => 'Could not fetch models and no Model ID was provided.',
                ], 422);
            }

            // Custom config for manual provider saving
            $customConfig = [
                'label' => $validated['label'],
                'endpoint' => $baseUrl . '/models', // Just for consistency
            ];

            $saved = $this->saveManualProviderAndModels($provider, $apiKey, $baseUrl, $models, $validated['label'], $request->user()?->id, $request->user()?->wilayah);

            $this->autoRouteAllUseCases($provider);

            return response()->json([
                'success' => true,
                'provider' => $provider,
                'models_count' => $saved['models_count'],
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    private function saveManualProviderAndModels(string $provider, string $apiKey, string $baseUrl, array $models, string $label, ?string $userId, ?string $wilayah): array
    {
        return DB::transaction(function () use ($provider, $apiKey, $baseUrl, $models, $label, $userId, $wilayah) {
            $providerId = DB::table('ai_providers')->where('slug', $provider)->value('id');

            if (! $providerId) {
                $providerId = DB::table('ai_providers')->insertGetId([
                    'name' => $label,
                    'slug' => $provider,
                    'type' => 'cloud',
                    'base_url' => $baseUrl,
                    'is_active' => true,
                    'meta' => json_encode(['manual' => true]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('ai_providers')->where('id', $providerId)->update([
                    'name' => $label,
                    'base_url' => $baseUrl,
                    'meta' => json_encode(['manual' => true]),
                    'updated_at' => now(),
                ]);
            }
            
            $providerKey = ProviderApiKey::create(
                [
                    'ai_provider_id' => $providerId,
                    'user_id' => $userId,
                    'wilayah' => $wilayah,
                    'provider' => $provider,
                    'display_name' => $label,
                    'label' => $label . ' Key',
                    'api_key_encrypted' => Crypt::encryptString($apiKey),
                    'encrypted_key' => Crypt::encryptString($apiKey),
                    'preferred_model' => $models[0]['model_id'] ?? null,
                    'priority' => 1,
                    'is_active' => true,
                    'status' => 'valid',
                    'status_message' => 'Manual configuration. Models: ' . count($models),
                    'last_checked_at' => now(),
                ]
            );

            $count = 0;

            foreach ($models as $model) {
                AiModel::create(
                    [
                        'provider' => $provider,
                        'model_id' => $model['model_id'],
                        'provider_api_key_id' => (string) $providerKey->id,
                        'name' => $model['name'],
                        'context_length' => is_numeric($model['context_length']) ? (int) $model['context_length'] : null,
                        'metadata' => $model['metadata'],
                        'is_active' => true,
                    ]
                );

                $count++;
            }

            return ['models_count' => $count];
        });
    }

    private function detectCandidates(string $apiKey): array
    {
        $byPrefix = match (true) {
            str_starts_with($apiKey, 'sk-or-') => ['openrouter'],
            str_starts_with($apiKey, 'sk-ant-') => ['anthropic'],
            str_starts_with($apiKey, 'gsk_') => ['groq'],
            str_starts_with($apiKey, 'nvapi-') => ['nvidia'],
            str_starts_with($apiKey, 'sk-') => ['openai', 'deepseek'],
            default => [],
        };

        if (!empty($byPrefix)) {
            return $byPrefix;
        }

        return array_keys(self::PROVIDERS);
    }

    private function fetchModels(string $provider, string $apiKey): array
    {
        $config = self::PROVIDERS[$provider] ?? null;
        if ($config === null) {
            throw new \RuntimeException('Provider is not supported.');
        }

        $request = Http::timeout(20)->acceptJson();

        if ($config['auth'] === 'anthropic') {
            $request = $request->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ]);
        } else {
            $request = $request->withToken($apiKey);
        }

        if ($provider === 'openrouter') {
            $request = $request->withHeaders([
                'HTTP-Referer' => config('app.url', 'http://localhost'),
                'X-Title' => 'SIMPAN-WA BPS',
            ]);
        }

        $response = $request->get($config['endpoint']);

        if (in_array($response->status(), [401, 403], true)) {
            throw new \RuntimeException('Invalid API Key. Validation failed.');
        }

        if ($response->failed()) {
            throw new \RuntimeException('Provider validation failed with HTTP ' . $response->status());
        }

        $data = $response->json();
        $models = $data['data'] ?? $data['models'] ?? [];

        if (! is_array($models)) {
            return [];
        }

        return $this->normalizeModels($provider, $models);
    }

    private function normalizeModels(string $provider, array $models): array
    {
        $normalized = [];

        foreach ($models as $model) {
            if (! is_array($model)) {
                continue;
            }

            $modelId = $model['id'] ?? $model['name'] ?? null;
            if (! is_string($modelId) || trim($modelId) === '') {
                continue;
            }

            $normalized[] = [
                'provider' => $provider,
                'model_id' => $modelId,
                'name' => $model['name'] ?? $model['display_name'] ?? $modelId,
                'context_length' => $model['context_length'] ?? $model['context_window'] ?? null,
                'metadata' => $model,
            ];
        }

        return $normalized;
    }

    private function saveProviderAndModels(string $provider, string $apiKey, array $models, ?string $userId, ?string $wilayah): array
    {
        return DB::transaction(function () use ($provider, $apiKey, $models, $userId, $wilayah) {
            $providerRow = DB::table('ai_providers')->where('slug', $provider)->first();

            if (! $providerRow) {
                $providerId = DB::table('ai_providers')->insertGetId([
                    'name' => self::PROVIDERS[$provider]['label'],
                    'slug' => $provider,
                    'type' => 'cloud',
                    'base_url' => parse_url(self::PROVIDERS[$provider]['endpoint'], PHP_URL_SCHEME) . '://' . parse_url(self::PROVIDERS[$provider]['endpoint'], PHP_URL_HOST),
                    'is_active' => true,
                    'meta' => json_encode(['auto_detected' => true]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $providerId = $providerRow->id;
            }

            $providerKey = ProviderApiKey::create(
                [
                    'ai_provider_id' => $providerId,
                    'user_id' => $userId,
                    'wilayah' => $wilayah,
                    'provider' => $provider,
                    'display_name' => self::PROVIDERS[$provider]['label'],
                    'label' => self::PROVIDERS[$provider]['label'] . ' Key',
                    'api_key_encrypted' => Crypt::encryptString($apiKey),
                    'encrypted_key' => Crypt::encryptString($apiKey),
                    'preferred_model' => $models[0]['model_id'] ?? null,
                    'priority' => 1,
                    'is_active' => true,
                    'status' => 'valid',
                    'status_message' => 'Validated by Smart Auto-Detect. Models loaded: ' . count($models),
                    'last_checked_at' => now(),
                ]
            );

            $count = 0;

            foreach ($models as $model) {
                AiModel::create(
                    [
                        'provider' => $provider,
                        'model_id' => $model['model_id'],
                        'provider_api_key_id' => (string) $providerKey->id,
                        'name' => $model['name'],
                        'context_length' => is_numeric($model['context_length']) ? (int) $model['context_length'] : null,
                        'metadata' => $model['metadata'],
                        'is_active' => true,
                    ]
                );

                $count++;
            }

            return ['models_count' => $count, 'key' => $providerKey];
        });
    }

    private function isAuthError(string $error): bool
    {
        return str_contains(strtolower($error), 'invalid api key')
            || str_contains(strtolower($error), '401')
            || str_contains(strtolower($error), '403');
    }

    private function safeError(string $error): string
    {
        $error = preg_replace('/Bearer\s+[A-Za-z0-9_\-.]+/i', 'Bearer [redacted]', $error) ?? $error;
        $error = preg_replace('/(sk-or-|sk-ant-|gsk_|sk-)[A-Za-z0-9_\-.]+/', '$1[redacted]', $error) ?? $error;

        return mb_substr($error, 0, 240);
    }

    /**
     * Automatically route all use cases to the newly added provider
     * 
     * This method sets all AI use cases (chatbot, analysis, faq_clustering, sentiment, transcription)
     * to use the specified provider when a new API key is added.
     * 
     * @param string $provider The provider to route all use cases to
     * @return void
     */
    private function applyKeyToRuntimeConfig(ProviderApiKey $key): void
    {
        try {
            $secret = $key->encrypted_key ?: $key->api_key_encrypted;
            $apiKey = $secret ? Crypt::decryptString($secret) : null;
            if ($apiKey) {
                config([
                    "ai.{$key->provider}.enabled" => true,
                    "ai.{$key->provider}.api_key" => $apiKey,
                    "ai.{$key->provider}.model" => $key->preferred_model ?: config("ai.{$key->provider}.model"),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed applying API key to runtime config', ['id' => $key->id, 'error' => $e->getMessage()]);
        }
    }

    private function autoRouteAllUseCases(string $provider): void
    {
        // Get all available use cases from config
        $useCases = config('ai.use_cases_default', []);
        
        // Build the override array with all use cases pointing to this provider
        $overrides = [];
        foreach (array_keys($useCases) as $useCase) {
            $overrides[$useCase] = $provider;
        }
        
        // Store in session for immediate effect
        session(['ai_use_case_overrides' => $overrides]);

        $user = request()->user();
        $keyQuery = ProviderApiKey::where('provider', $provider)->where('status', 'valid');
        if ($user) {
            $keyQuery->forWilayah($user->wilayah);
        }
        if ($key = $keyQuery->latest('last_checked_at')->first()) {
            $this->applyKeyToRuntimeConfig($key);
        }
        
        Log::info("Auto-routed all use cases to provider: {$provider}", [
            'use_cases' => array_keys($overrides),
            'provider' => $provider,
        ]);
    }
}
