<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\AIController;
use App\Models\ProviderApiKey;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

class RecoverAiProviders extends Command
{
    protected $signature = 'ai:recover
        {--cooldown= : Minutes since last check before retrying (default: 5)}';

    protected $description = 'Auto-recover failed AI providers by rechecking their chat capability';

    public function handle(): int
    {
        $cooldown = (int) ($this->option('cooldown') ?? config('ai.recovery_cooldown', 5));

        $this->info("Checking failed keys with {$cooldown}min cooldown...");

        $failedKeys = ProviderApiKey::where('is_active', true)
            ->where(function ($q) use ($cooldown) {
                // Failed keys that haven't been checked recently
                $q->whereIn('status', ['error', 'exhausted', 'rate_limited'])
                  ->where(function ($q2) use ($cooldown) {
                      $q2->whereNull('last_checked_at')
                        ->orWhere('last_checked_at', '<=', now()->subMinutes($cooldown));
                  });
                // Also re-check valid keys that don't have response_time_ms yet
                $q->orWhere('status', 'valid')
                  ->whereNull('response_time_ms');
            })
            ->get();

        if ($failedKeys->isEmpty()) {
            $this->info('No failed keys to recover.');
            return self::SUCCESS;
        }

        $this->line("Found {$failedKeys->count()} key(s) to recheck...");

        $builtIn = ['groq', 'gemini', 'openrouter', 'deepseek'];
        $recovered = 0;

        foreach ($failedKeys as $key) {
            $this->output->write("  {$key->provider}... ");

            $apiKey = $this->decryptKey($key);
            if ($apiKey === null) {
                $this->warn('cannot decrypt, skipped');
                continue;
            }

            try {
                if (in_array($key->provider, $builtIn, true)) {
                    $ok = $this->testChat($key, $apiKey);
                } else {
                    $ok = $this->testModels($key, $apiKey);
                }

                if ($ok) {
                    $recovered++;
                    $this->info('RECOVERED');
                } else {
                    $key->update(['last_checked_at' => now()]);
                    $this->line('still failing');
                }
            } catch (\Throwable $e) {
                $key->update(['last_checked_at' => now()]);
                $this->warn('error: ' . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info("Done. {$recovered} key(s) recovered out of {$failedKeys->count()}.");

        return self::SUCCESS;
    }

    private function testChat(ProviderApiKey $key, string $decryptedKey): bool
    {
        $baseUrl = $this->getBaseUrl($key->provider);
        $model = $key->preferred_model ?: $this->defaultModel($key->provider);

        // Audio models (whisper) — test via models endpoint instead
        if (str_contains($model, 'whisper')) {
            $start = hrtime(true);
            $response = Http::timeout(10)
                ->acceptJson()
                ->withToken($decryptedKey)
                ->get($baseUrl . '/models');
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
                return true;
            }
            return false;
        }

        $start = hrtime(true);
        $response = Http::timeout(12)
            ->withToken($decryptedKey)
            ->post($baseUrl . '/chat/completions', [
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
        }

        return $response->successful();
    }

    private function testModels(ProviderApiKey $key, string $decryptedKey): bool
    {
        $baseUrl = config("ai.{$key->provider}.base_url", '');
        if (empty($baseUrl)) {
            $baseUrl = \Illuminate\Support\Facades\DB::table('ai_providers')
                ->where('slug', $key->provider)
                ->value('base_url');
            $baseUrl = $baseUrl ? rtrim($baseUrl, '/') : '';
        }

        if (empty($baseUrl)) {
            return false;
        }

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
        }

        return $response->successful();
    }

    private function decryptKey(ProviderApiKey $key): ?string
    {
        if (!empty($key->encrypted_key)) {
            try {
                return Crypt::decryptString($key->encrypted_key);
            } catch (\Throwable) {}
        }
        if (!empty($key->api_key_encrypted)) {
            try {
                return Crypt::decryptString($key->api_key_encrypted);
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

    private function defaultModel(string $provider): string
    {
        return match ($provider) {
            'groq' => 'llama-3.3-70b-versatile',
            'gemini' => 'gemini-1.5-flash',
            'openrouter' => 'openai/gpt-4o-mini',
            'deepseek' => 'deepseek-chat',
            'nvidia' => '01-ai/yi-large',
            default => 'default',
        };
    }
}
