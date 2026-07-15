<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * DeepSeek Provider - Chinese AI company with competitive models
 * API: https://platform.deepseek.com/api-docs/
 * OpenAI-compatible API, good fallback option
 */
class DeepSeekProvider implements AIProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://api.deepseek.com/v1';
    private string $model;

    public function __construct()
    {
        $this->apiKey = config('ai.deepseek.api_key', '');
        $this->model = config('ai.deepseek.model', 'deepseek-chat');
    }

    public function generate(string $prompt, array $options = []): string
    {
        $apiKey = $options['api_key'] ?? config('ai.deepseek.api_key', $this->apiKey);
        if (empty($apiKey)) {
            throw new \Exception('DeepSeek API key not configured');
        }

        $model = $options['model'] ?? $this->model;
        $maxTokens = $options['max_tokens'] ?? 500;
        $temperature = $options['temperature'] ?? 0.7;

        try {
            $response = Http::timeout((int) config('ai.deepseek.timeout', 12))
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post("{$this->baseUrl}/chat/completions", [
                    'model' => $model,
                    'messages' => array_values(array_filter([
                        !empty($options['system']) ? ['role' => 'system', 'content' => $options['system']] : null,
                        ['role' => 'user', 'content' => $prompt],
                    ])),
                    'max_tokens' => $maxTokens,
                    'temperature' => $temperature,
                ]);

            if ($response->failed()) {
                throw new \Exception("DeepSeek API error: " . $response->body());
            }

            $data = $response->json();
            $content = $data['choices'][0]['message']['content'] ?? '';

            if (empty($content)) {
                throw new \Exception('Empty response from DeepSeek');
            }

            return trim($content);
        } catch (\Throwable $e) {
            Log::error('DeepSeek API call failed', [
                'error' => $e->getMessage(),
                'prompt_length' => strlen($prompt),
            ]);
            throw $e;
        }
    }

    public function healthCheck(): array
    {
        $apiKey = config('ai.deepseek.api_key', $this->apiKey);
        if (empty($apiKey)) {
            return [
                'status' => 'error',
                'error' => 'API key not configured',
            ];
        }

        $start = microtime(true);

        try {
            $result = $this->generate('Hello', ['api_key' => $apiKey, 'max_tokens' => 5]);
            $responseTime = round((microtime(true) - $start) * 1000, 2);

            return [
                'status' => 'ok',
                'response_time' => $responseTime,
                'model' => $this->model,
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage(),
            ];
        }
    }

    public function getName(): string
    {
        return 'deepseek';
    }

    public function isAvailable(): bool
    {
        try {
            $this->generate('ping', ['max_tokens' => 1]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getAvailableModels(): array
    {
        try {
            $apiKey = config('ai.deepseek.api_key', $this->apiKey);
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                ])
                ->get("{$this->baseUrl}/models");

            if ($response->successful()) {
                $models = $response->json('data', []);
                return array_map(fn($m) => [
                    'id' => $m['id'],
                    'name' => $m['id'],
                    'owned_by' => $m['owned_by'] ?? '',
                ], $models);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to list DeepSeek models', ['error' => $e->getMessage()]);
        }

        return [];
    }
}
