<?php

namespace App\Services\AI;

use App\Models\ProviderApiKey;
use App\Services\AI\ManualProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AIProviderManager
{
    private array $providers = [];
    private string $preferredProvider;
    private bool $initialized = false;
    private ?string $wilayahOverride = null;

    private static array $keyCounters = [];

    private const KEY_STATUS_VALID        = 'valid';
    private const KEY_STATUS_RATE_LIMITED = 'rate_limited';
    private const KEY_STATUS_EXHAUSTED    = 'exhausted';
    private const KEY_STATUS_INVALID      = 'invalid';

    private const RATE_LIMIT_COOLDOWN_SECONDS = 60;

    public function __construct(
        private readonly GroqProvider $groq,
        private readonly GeminiProvider $gemini,
        private readonly OpenRouterProvider $openRouter,
        private readonly DeepSeekProvider $deepSeek,
    ) {
        $this->preferredProvider = config('ai.provider', 'auto');
    }

    /**
     * Override wilayah for contexts where auth user isn't available
     * (e.g., CLI commands, queue jobs). Pass null to show all keys.
     */
    public function setWilayah(?string $wilayah): void
    {
        $this->wilayahOverride = $wilayah;
        $this->initialized = false;
    }

    private function resolveWilayah(): ?string
    {
        if ($this->wilayahOverride !== null) {
            return $this->wilayahOverride;
        }

        $user = Auth::user() ?? request()->user();
        return $user?->wilayah;
    }

    private function ensureInitialized(): void
    {
        if ($this->initialized) {
            return;
        }
        $this->initializeProviders();
        $this->initialized = true;
    }

    private function initializeProviders(): void
    {
        $wilayah = $this->resolveWilayah();
        $priority = config('ai.fallback_priority', []);

        Log::info("AIProviderManager initializing for wilayah: " . ($wilayah ?: 'ALL'));

        $activeKeys = ProviderApiKey::viable()
            ->when($wilayah, fn($q) => $q->forWilayah($wilayah))
            ->orderBy('priority')
            ->latest('last_checked_at')
            ->get()
            ->groupBy('provider');

        $this->providers = [
            'ollama' => [
                'instance' => config('ai.ollama.enabled', false) ? app(OllamaProvider::class) : null,
                'enabled' => config('ai.ollama.enabled', false),
                'keys' => [],
                'priority' => (int) ($priority['ollama'] ?? 99),
            ],
            'groq' => [
                'instance' => $this->groq,
                'enabled' => $this->isProviderEnabled('groq', $activeKeys),
                'keys' => $activeKeys->get('groq', collect())->all(),
                'priority' => (int) ($priority['groq'] ?? 1),
            ],
            'gemini' => [
                'instance' => $this->gemini,
                'enabled' => $this->isProviderEnabled('gemini', $activeKeys),
                'keys' => $activeKeys->get('gemini', collect())->all(),
                'priority' => (int) ($priority['gemini'] ?? 2),
            ],
            'openrouter' => [
                'instance' => $this->openRouter,
                'enabled' => $this->isProviderEnabled('openrouter', $activeKeys),
                'keys' => $activeKeys->get('openrouter', collect())->all(),
                'priority' => (int) ($priority['openrouter'] ?? 3),
            ],
            'deepseek' => [
                'instance' => $this->deepSeek,
                'enabled' => $this->isProviderEnabled('deepseek', $activeKeys),
                'keys' => $activeKeys->get('deepseek', collect())->all(),
                'priority' => (int) ($priority['deepseek'] ?? 4),
            ],
        ];

        $this->overrideBuiltInConfigWithDatabaseKeys($activeKeys);
        $customProviders = $this->loadCustomProviders($wilayah, $priority);

        foreach ($customProviders as $name => $config) {
            if (isset($this->providers[$name])) {
                $this->providers[$name]['keys'] = array_merge($this->providers[$name]['keys'], $config['keys']);
                $this->providers[$name]['enabled'] = true;
            } else {
                $this->providers[$name] = $config;
            }
        }

        foreach ($this->providers as $name => $config) {
            $keyCount = count($config['keys'] ?? []);
            $configSource = $keyCount > 0 ? "{$keyCount} db key(s)" : 'config .env';
            Log::info("AI Provider {$name}: " . ($config['enabled'] ? "enabled ({$configSource})" : 'disabled'));
        }

        uasort($this->providers, fn($a, $b) => $a['priority'] <=> $b['priority']);
    }

    // Keep all existing methods: isProviderEnabled, overrideBuiltInConfigWithDatabaseKeys,
    // loadCustomProviders, decryptApiKey, getNextViableKey, recordTokenUsageOnKey,
    // markKeyStatus, isRateLimitError, isQuotaExhaustedError, isAuthError,
    // classifyAndMarkError, generate, generateForUseCase, setProvider,
    // getCurrentProvider, analyzeSentiment, chat, selectBestTemplate,
    // generateWithContext, getAvailableProviders, getProviderStatus,
    // getProviderModels, getProviders, getProvider, getUseCases,
    // healthCheck, safeFallbackForUseCase

    private function isProviderEnabled(string $provider, iterable $activeKeysGrouped): bool
    {
        if (isset($activeKeysGrouped[$provider]) && $activeKeysGrouped[$provider]->isNotEmpty()) {
            return true;
        }
        return config("ai.{$provider}.enabled", false) && !empty(config("ai.{$provider}.api_key"));
    }

    private function overrideBuiltInConfigWithDatabaseKeys(iterable $activeKeysGrouped): void
    {
        $builtIns = ['groq', 'gemini', 'openrouter', 'deepseek'];

        foreach ($builtIns as $provider) {
            $keys = $activeKeysGrouped[$provider] ?? collect();
            if ($keys->isNotEmpty()) {
                $firstKey = $this->decryptApiKey($keys->first());
                if ($firstKey) {
                    config(["ai.{$provider}.api_key" => $firstKey]);
                }
            }
        }
    }

    private function loadCustomProviders(?string $wilayah, array $priority): array
    {
        $customProviders = [];

        $customKeys = ProviderApiKey::viable()
            ->when($wilayah, fn($q) => $q->forWilayah($wilayah))
            ->whereNotIn('provider', ['ollama', 'groq', 'gemini', 'openrouter', 'deepseek'])
            ->orderBy('priority')
            ->latest('last_checked_at')
            ->get()
            ->groupBy('provider');

        foreach ($customKeys as $providerName => $keys) {
            $firstKey = $keys->first();
            if (empty($firstKey->ai_provider_id)) {
                continue;
            }

            $providerRow = DB::table('ai_providers')->find($firstKey->ai_provider_id);
            if (! $providerRow || empty($providerRow->base_url)) {
                continue;
            }

            $apiKey = $this->decryptApiKey($firstKey);
            if (empty($apiKey)) {
                continue;
            }

            $model = $firstKey->preferred_model ?: null;
            $provider = new ManualProvider(
                $firstKey->provider,
                $providerRow->name ?: ucfirst($firstKey->provider),
                $providerRow->base_url,
                $apiKey,
                $model,
                (int) config("ai.{$firstKey->provider}.timeout", 20)
            );

            $customProviders[$firstKey->provider] = [
                'instance' => $provider,
                'enabled' => true,
                'keys' => $keys->all(),
                'priority' => (int) ($priority[$firstKey->provider] ?? 50),
            ];
        }

        return $customProviders;
    }

    private function decryptApiKey(ProviderApiKey $key): ?string
    {
        if (!empty($key->encrypted_key)) {
            try {
                return \Illuminate\Support\Facades\Crypt::decryptString($key->encrypted_key);
            } catch (\Throwable $e) {
                Log::warning("Failed to decrypt API key for provider {$key->provider}", ['error' => $e->getMessage()]);
            }
        }

        if (!empty($key->api_key_encrypted)) {
            try {
                return \Illuminate\Support\Facades\Crypt::decryptString($key->api_key_encrypted);
            } catch (\Throwable $e) {
                Log::warning("Failed to decrypt legacy API key for provider {$key->provider}", ['error' => $e->getMessage()]);
            }
        }

        // FALLBACK: baca dari .env / config jika decrypt DB gagal
        $fallbackKey = $this->getEnvFallbackKey($key->provider);
        if ($fallbackKey) {
            return $fallbackKey;
        }

        return null;
    }

    /**
     * Fallback ke .env/config ketika decrypt dari database gagal (APP_KEY berubah).
     */
    private function getEnvFallbackKey(string $provider): ?string
    {
        $provider = strtolower($provider);
        $envKey = match ($provider) {
            'groq' => config('ai.groq.api_key') ?: config('services.groq.key'),
            'gemini' => config('ai.gemini.api_key'),
            'openrouter' => config('ai.openrouter.api_key'),
            'deepseek' => config('ai.deepseek.api_key'),
            default => config("ai.{$provider}.api_key"),
        };

        if ($envKey && trim($envKey) !== '') {
            Log::info("AIProviderManager: using .env fallback key for provider {$provider}");
            return trim($envKey);
        }

        return null;
    }

    private function getNextViableKey(string $provider): ?object
    {
        $this->ensureInitialized();

        $keys = $this->providers[$provider]['keys'] ?? [];

        $viable = array_filter($keys, function ($key) {
            if ($key->is_active === false || $key->is_active === 0) return false;

            if ($key->status === self::KEY_STATUS_INVALID || $key->status === self::KEY_STATUS_EXHAUSTED) {
                return false;
            }

            if ($key->monthly_token_limit > 0 && $key->tokens_used >= $key->monthly_token_limit) {
                return false;
            }

            if ($key->status === self::KEY_STATUS_RATE_LIMITED) {
                $cooldownExpired = $key->last_checked_at === null
                    || now()->diffInSeconds($key->last_checked_at) >= self::RATE_LIMIT_COOLDOWN_SECONDS;
                if (!$cooldownExpired) {
                    return false;
                }
            }

            return true;
        });

        if (empty($viable)) {
            return null;
        }

        $viable = array_values($viable);

        if (!isset(self::$keyCounters[$provider])) {
            self::$keyCounters[$provider] = 0;
        }

        $index = self::$keyCounters[$provider] % count($viable);
        self::$keyCounters[$provider]++;

        $keyModel = $viable[$index];

        $decrypted = $this->decryptApiKey($keyModel);
        if (empty($decrypted)) {
            return null;
        }

        return (object) [
            'model' => $keyModel,
            'key'   => $decrypted,
        ];
    }

    private function recordTokenUsageOnKey(ProviderApiKey $key, string $prompt, string $result): void
    {
        $inputTokens = (int) ceil(mb_strlen($prompt) / 4);
        $outputTokens = (int) ceil(mb_strlen($result) / 4);
        $totalTokens = max(1, $inputTokens + $outputTokens);

        try {
            ProviderApiKey::where('id', $key->id)
                ->where('is_active', true)
                ->increment('tokens_used', $totalTokens);
        } catch (\Throwable $e) {
            Log::warning('Failed to record token usage', [
                'key_id'  => $key->id,
                'provider' => $key->provider,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    private function markKeyStatus(ProviderApiKey $key, string $status, string $errorMessage = ''): void
    {
        $update = [
            'status'          => $status,
            'last_checked_at' => now(),
        ];

        if ($errorMessage) {
            $update['last_error'] = mb_substr($errorMessage, 0, 500);
            $update['status_message'] = match ($status) {
                self::KEY_STATUS_RATE_LIMITED => 'Rate limited at ' . now()->toDateTimeString(),
                self::KEY_STATUS_EXHAUSTED    => 'Quota exhausted: ' . mb_substr($errorMessage, 0, 200),
                self::KEY_STATUS_INVALID      => 'Invalid: ' . mb_substr($errorMessage, 0, 200),
                default                       => $errorMessage,
            };
        }

        if ($status === self::KEY_STATUS_VALID) {
            $update['last_error'] = null;
        }

        try {
            ProviderApiKey::where('id', $key->id)->update($update);
        } catch (\Throwable $e) {
            Log::warning('Failed to update key status', [
                'key_id' => $key->id,
                'error'  => $e->getMessage(),
            ]);
        }

        $key->setAttribute('status', $status);
        $key->setAttribute('last_checked_at', $update['last_checked_at']);
        if (isset($update['last_error'])) {
            $key->setAttribute('last_error', $update['last_error']);
        }
    }

    private function isRateLimitError(string $message): bool
    {
        return str_contains($message, '429')
            || str_contains($message, 'rate limit')
            || str_contains($message, 'rate_limit')
            || str_contains($message, 'RateLimit')
            || str_contains($message, 'too many requests')
            || str_contains($message, 'Too Many Requests');
    }

    private function isQuotaExhaustedError(string $message): bool
    {
        return str_contains($message, 'Insufficient Balance')
            || str_contains($message, 'insufficient_quota')
            || str_contains($message, 'quota exceeded')
            || str_contains($message, 'exceeded your')
            || str_contains($message, 'token limit reached')
            || str_contains($message, 'max_tokens');
    }

    private function isAuthError(string $message): bool
    {
        return str_contains($message, '401')
            || str_contains($message, '403')
            || str_contains($message, 'unauthorized')
            || str_contains($message, 'forbidden')
            || str_contains($message, 'invalid_api_key')
            || str_contains($message, 'Invalid Authentication');
    }

    private function classifyAndMarkError(ProviderApiKey $key, string $errorMessage): void
    {
        if ($this->isRateLimitError($errorMessage)) {
            $this->markKeyStatus($key, self::KEY_STATUS_RATE_LIMITED, $errorMessage);
            Log::warning("AI key rate-limited: {$key->id} ({$key->provider})", [
                'error' => $errorMessage,
            ]);
        } elseif ($this->isQuotaExhaustedError($errorMessage)) {
            $this->markKeyStatus($key, self::KEY_STATUS_EXHAUSTED, $errorMessage);
            Log::warning("AI key exhausted: {$key->id} ({$key->provider})", [
                'error' => $errorMessage,
            ]);
        } elseif ($this->isAuthError($errorMessage)) {
            $this->markKeyStatus($key, self::KEY_STATUS_INVALID, $errorMessage);
            Log::error("AI key invalid: {$key->id} ({$key->provider})", [
                'error' => $errorMessage,
            ]);
        } else {
            $this->markKeyStatus($key, self::KEY_STATUS_RATE_LIMITED, $errorMessage);
            Log::warning("AI key transient error: {$key->id} ({$key->provider})", [
                'error' => $errorMessage,
            ]);
        }
    }

    /**
     * Define model power tiers for complexity routing.
     */
    private const POWERFUL_MODELS = [
        'llama-3.3-70b-versatile',
        'llama-3.1-70b-versatile',
        'llama-3.1-405b',
        'llama-3.2-90b',
        'mixtral-8x7b',
        'claude-3.5-sonnet',
        'claude-3-opus',
        'gpt-4o',
        'gpt-4',
        'gemini-2.5-flash',
        'gemini-1.5-pro',
    ];

    private const FAST_MODELS = [
        'llama-3.1-8b-instant',
        'llama-3.2-3b',
        'llama-3.2-1b',
        'gemini-2.0-flash',
        'gemini-1.5-flash',
        'gpt-4o-mini',
        'openrouter/free',
    ];

    public function generate(string $prompt, array $options = []): string
    {
        $this->ensureInitialized();

        $providers = $this->getAvailableProviders();
        $complexity = $options['complexity'] ?? 'medium';
        unset($options['complexity']); // don't pass to provider

        $errors = [];

        foreach ($providers as $name => $config) {
            $instance = $config['instance'];
            $providerKeys = $config['keys'] ?? [];
            $hasDbKeys = count($providerKeys) > 0;

            if (!$hasDbKeys) {
                try {
                    Log::info("Trying AI provider: {$name} (env key)", [
                        'prompt_length' => strlen($prompt),
                    ]);
                    $result = $instance->generate($prompt, $options);
                    if (!empty($result)) {
                        Log::info("AI provider success: {$name}");
                        return $result;
                    }
                } catch (\Throwable $e) {
                    $errors[$name] = $e->getMessage();
                    continue;
                }
            }

            // Sort keys by model preference for the given complexity
            $keyOrder = $this->sortKeysByComplexity($providerKeys, $complexity);
            $maxAttempts = count($keyOrder);

            foreach ($keyOrder as $keyModel) {
                $decrypted = $this->decryptApiKey($keyModel);
                if (empty($decrypted)) continue;

                // Skip non-viable keys
                if (!$this->isKeyViable($keyModel)) continue;

                try {
                    Log::info("Trying AI provider: {$name}", [
                        'key_id' => $keyModel->id,
                        'model' => $keyModel->preferred_model ?? 'default',
                        'complexity' => $complexity,
                        'prompt_length' => strlen($prompt),
                    ]);

                    $options['api_key'] = $decrypted;
                    if (!empty($keyModel->preferred_model)) {
                        $options['model'] = $keyModel->preferred_model;
                    }
                    $result = $instance->generate($prompt, $options);

                    if (!empty($result)) {
                        Log::info("AI provider success: {$name}", [
                            'key_id' => $keyModel->id,
                            'model' => $keyModel->preferred_model ?? 'default',
                        ]);
                        $this->recordTokenUsageOnKey($keyModel, $prompt, $result);
                        $this->markKeyStatus($keyModel, self::KEY_STATUS_VALID);
                        return $result;
                    }
                } catch (\Throwable $e) {
                    $this->classifyAndMarkError($keyModel, $e->getMessage());
                    continue;
                }
            }

            $errors[$name] = 'All keys exhausted or failed';
        }

        Log::error('All AI providers failed', ['errors' => $errors]);
        throw new \Exception('All AI providers unavailable: ' . json_encode($errors));
    }

    /**
     * Sort keys so that preferred models for the given complexity come first.
     */
    private function sortKeysByComplexity(array $keys, string $complexity): array
    {
        if ($complexity === 'high') {
            // Prefer powerful models first, then fallback to any
            usort($keys, function ($a, $b) {
                $aPower = in_array($a->preferred_model, self::POWERFUL_MODELS) ? 0 : 1;
                $bPower = in_array($b->preferred_model, self::POWERFUL_MODELS) ? 0 : 1;
                return $aPower <=> $bPower;
            });
        } elseif ($complexity === 'low') {
            // Prefer fast/small models first
            usort($keys, function ($a, $b) {
                $aFast = in_array($a->preferred_model, self::FAST_MODELS) ? 0 : 1;
                $bFast = in_array($b->preferred_model, self::FAST_MODELS) ? 0 : 1;
                return $aFast <=> $bFast;
            });
        }
        // medium: keep default order (round-robin)

        return $keys;
    }

    /**
     * Check if a single key is viable (non-blocked, within limits).
     */
    private function isKeyViable(ProviderApiKey $key): bool
    {
        if ($key->is_active === false || $key->is_active === 0) return false;
        if ($key->status === self::KEY_STATUS_INVALID || $key->status === self::KEY_STATUS_EXHAUSTED) return false;
        if ($key->monthly_token_limit > 0 && $key->tokens_used >= $key->monthly_token_limit) return false;
        if ($key->status === self::KEY_STATUS_RATE_LIMITED) {
            $cooldownExpired = $key->last_checked_at === null
                || now()->diffInSeconds($key->last_checked_at) >= self::RATE_LIMIT_COOLDOWN_SECONDS;
            if (!$cooldownExpired) return false;
        }
        return true;
    }

    public function generateForUseCase(string $useCase, string $prompt, array $options = []): string
    {
        $this->ensureInitialized();

        $complexity = $options['complexity'] ?? 'medium';
        unset($options['complexity']); // don't pass to provider instance

        $sessionOverrides = session('ai_use_case_overrides', []);
        $preferred = array_key_exists($useCase, $sessionOverrides)
            ? $sessionOverrides[$useCase]
            : config('ai.use_cases.' . $useCase, 'gemini');

        Log::info("AI UseCase: {$useCase}, preferred provider: {$preferred}, complexity: {$complexity}");

        if ($preferred !== 'auto' && isset($this->providers[$preferred]) && $this->providers[$preferred]['enabled']) {
            $providerKeys = $this->providers[$preferred]['keys'] ?? [];
            $keyOrder = $this->sortKeysByComplexity($providerKeys, $complexity);

            foreach ($keyOrder as $keyModel) {
                $decrypted = $this->decryptApiKey($keyModel);
                if (empty($decrypted) || !$this->isKeyViable($keyModel)) continue;

                try {
                    $options['api_key'] = $decrypted;
                    if (!empty($keyModel->preferred_model)) {
                        $options['model'] = $keyModel->preferred_model;
                    }

                    $result = $this->providers[$preferred]['instance']->generate($prompt, $options);

                    if (!empty($result)) {
                        Log::info("AI UseCase {$useCase} handled by preferred provider: {$preferred}");
                        $this->recordTokenUsageOnKey($keyModel, $prompt, $result);
                        $this->markKeyStatus($keyModel, self::KEY_STATUS_VALID);
                        
                        // Clean AI response dari artifacts
                        return $this->cleanAiResponse($result);
                    }
                } catch (\Throwable $e) {
                    $this->classifyAndMarkError($keyModel, $e->getMessage());
                    Log::warning("AI UseCase {$useCase} preferred provider {$preferred} key failed, falling back", [
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        try {
            $result = $this->generate($prompt, $options);
            // Clean AI response dari artifacts
            return $this->cleanAiResponse($result);
        } catch (\Throwable $e) {
            Log::warning("AI UseCase {$useCase} all providers failed; returning safe fallback", [
                'error' => $e->getMessage(),
            ]);
            return $this->safeFallbackForUseCase($useCase);
        }
    }

    /**
     * Clean AI response dari artifacts seperti <think>, <analysis>, dll
     */
    private function cleanAiResponse(string $response): string
    {
        // Remove <think>...</think> blocks (both closed and unclosed)
        $response = preg_replace('/<think>.*?(?:<\/think>|\z)/is', '', $response);
        
        // Remove other XML-like tags yang umum dari AI
        $response = preg_replace('/<\/?(?:analysis|reasoning|process|thinking)>/i', '', $response);
        
        // Remove "Here's a thinking process:" dan sejenisnya
        $response = preg_replace('/Here\'?s? (?:a |the )?(?:thinking|thought|reasoning|analysis) process:.*?(?=\n\n|\z)/is', '', $response);
        
        // Remove markdown-style thinking sections
        $response = preg_replace('/\*\*(?:Thinking|Analysis|Process|Reasoning):\*\*.*?(?=\n\n|\z)/is', '', $response);
        
        // Remove numbered thinking steps
        $response = preg_replace('/^\d+\.\s+\*\*.*?\*\*.*?(?=\n\n|\z)/ims', '', $response);
        
        // Remove "Here's a thinking process" or similar intro lines
        $response = preg_replace('/^.*?Here\'?s? (?:a |the )?(?:thinking|thought|reasoning|analysis).*?\n/is', '', $response);
        
        // Clean multiple newlines
        $response = preg_replace('/\n{3,}/', "\n\n", $response);
        
        return trim($response);
    }

    public function setProvider(string $provider): void
    {
        $this->ensureInitialized();

        if (isset($this->providers[$provider]) || $provider === 'auto') {
            $this->preferredProvider = $provider;
            Log::info("AI provider set to: {$provider}");
        }
    }

    public function getCurrentProvider(): string
    {
        return $this->preferredProvider;
    }

    public function analyzeSentiment(string $text): string
    {
        $this->ensureInitialized();

        $prompt = "Analisis sentimen pesan berikut dan jawab HANYA dengan satu kata: 'positif', 'netral', atau 'negatif'.\n\nPesan: {$text}\n\nSentimen:";

        try {
            $result = $this->generate($prompt, ['max_tokens' => 10]);
            $sentiment = strtolower(trim($result));

            if (in_array($sentiment, ['positif', 'netral', 'negatif'], true)) {
                return $sentiment;
            }

            if (str_contains($sentiment, 'positif')) return 'positif';
            if (str_contains($sentiment, 'negatif')) return 'negatif';

            return 'netral';
        } catch (\Throwable $e) {
            Log::debug('Sentiment analysis failed, defaulting to netral', ['error' => $e->getMessage()]);
            return 'netral';
        }
    }

    public function chat(string $prompt, array $options = []): string
    {
        $this->ensureInitialized();
        return $this->generate($prompt, $options);
    }

    public function selectBestTemplate(string $userMessage, array $templates): ?array
    {
        $this->ensureInitialized();

        if (empty($templates)) {
            return null;
        }

        $templateList = '';
        foreach ($templates as $idx => $tpl) {
            $templateList .= ($idx + 1) . ". Keyword: {$tpl['keyword']}\n   Jawaban: " . mb_substr($tpl['answer'], 0, 100) . "...\n\n";
        }

        $prompt = "User bertanya: \"{$userMessage}\"\n\n"
            . "Template jawaban yang tersedia:\n{$templateList}\n"
            . "Pilih template yang PALING SESUAI dengan pertanyaan user. "
            . "Jawab HANYA dengan nomor template (1, 2, 3, dst). Jika tidak ada yang cocok, jawab '0'.";

        try {
            $result = $this->generate($prompt, ['max_tokens' => 5]);
            $selected = (int) preg_replace('/[^0-9]/', '', $result);

            if ($selected > 0 && $selected <= count($templates)) {
                return $templates[$selected - 1];
            }
        } catch (\Throwable $e) {
            Log::warning('AI template selection failed', ['error' => $e->getMessage()]);
        }

        return null;
    }

    public function generateWithContext(string $question, array $context = []): string
    {
        $this->ensureInitialized();

        $contextText = '';

        if (!empty($context['wilayah'])) {
            $contextText .= "Wilayah: {$context['wilayah']}\n";
        }

        if (!empty($context['knowledge_base'])) {
            $contextText .= "Referensi:\n" . implode("\n", $context['knowledge_base']) . "\n\n";
        }

        $prompt = "{$contextText}Pertanyaan user: {$question}\n\nJawab dengan informatif dan ramah:";

        return $this->generate($prompt, ['max_tokens' => 500]);
    }

    private function getAvailableProviders(): array
    {
        $this->ensureInitialized();

        if ($this->preferredProvider !== 'auto') {
            if (isset($this->providers[$this->preferredProvider])) {
                $p = $this->providers[$this->preferredProvider];
                if ($p['enabled']) {
                    return [$this->preferredProvider => $p];
                }
            }
        }

        return array_filter($this->providers, fn($p) => $p['enabled']);
    }

    public function getProviderStatus(): array
    {
        $this->ensureInitialized();

        $status = [];

        foreach ($this->providers as $name => $config) {
            $hasViableKeys = false;
            $totalKeys = count($config['keys'] ?? []);
            $viableCount = 0;

            foreach ($config['keys'] ?? [] as $key) {
                if ($key->status === self::KEY_STATUS_VALID) {
                    $viableCount++;
                    $hasViableKeys = true;
                }
            }

            $status[$name] = [
                'status'       => $config['enabled'] ? 'ok' : 'disabled',
                'enabled'      => $config['enabled'],
                'priority'     => $config['priority'],
                'total_keys'   => $totalKeys,
                'viable_keys'  => $viableCount,
                'model'        => config("ai.{$name}.model", ''),
                'label'        => match($name) {
                    'ollama'    => 'Ollama (Local)',
                    'groq'      => 'Groq',
                    'gemini'    => 'Google Gemini',
                    'openrouter' => 'OpenRouter',
                    'deepseek'  => 'DeepSeek',
                    default     => ucfirst($name),
                },
            ];
        }

        return $status;
    }

    public function getProviderModels(string $provider): array
    {
        $this->ensureInitialized();

        if (!isset($this->providers[$provider]) || !$this->providers[$provider]['enabled']) {
            return [];
        }

        try {
            return $this->providers[$provider]['instance']->getAvailableModels();
        } catch (\Throwable $e) {
            Log::warning("Failed to get models for {$provider}", ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function getProviders(): array
    {
        $this->ensureInitialized();
        return array_keys($this->providers);
    }

    public function getProvider(string $name): ?AIProviderInterface
    {
        $this->ensureInitialized();

        if (isset($this->providers[$name]) && $this->providers[$name]['enabled']) {
            return $this->providers[$name]['instance'];
        }

        return null;
    }

    public function getUseCases(): array
    {
        return array_keys(config('ai.use_cases', []));
    }

    public function healthCheck(): array
    {
        $this->ensureInitialized();

        $status = [];

        foreach ($this->providers as $name => $config) {
            if (!$config['enabled']) {
                $status[$name] = ['status' => 'disabled'];
                continue;
            }

            try {
                $result = $config['instance']->healthCheck();
                $status[$name] = [
                    'status' => 'ok',
                    'response_time' => $result['response_time'] ?? null,
                ];
            } catch (\Throwable $e) {
                $status[$name] = [
                    'status' => 'error',
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $status;
    }

    private function safeFallbackForUseCase(string $useCase): string
    {
        return match ($useCase) {
            'sentiment' => 'netral',
            'template_select' => 'NONE',
            'faq_clustering' => '[]',
            'analysis' => 'Analisis AI sementara tidak tersedia. Data tetap ditampilkan menggunakan ringkasan sistem.',
            'customer_reply' => 'Terima kasih, pesan Anda sudah kami terima. Petugas PST akan menindaklanjuti secepatnya.',
            'transcription' => '',
            'chatbot' => '[FALLBACK]',
            default => '',
        };
    }
}
