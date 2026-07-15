<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ManualProvider implements AIProviderInterface
{
    private string $slug;
    private string $name;
    private string $baseUrl;
    private string $apiKey;
    private ?string $defaultModel;
    private int $timeout;

    public function __construct(
        string $slug,
        string $name,
        string $baseUrl,
        string $apiKey,
        ?string $defaultModel = null,
        int $timeout = 20,
    ) {
        $this->slug = $slug;
        $this->name = $name;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->defaultModel = $defaultModel;
        $this->timeout = $timeout;
    }

    public function generate(string $prompt, array $options = []): string
    {
        $apiKey = $options['api_key'] ?? $this->apiKey;
        if (empty($apiKey)) {
            throw new \Exception("{$this->name} API key not configured");
        }

        $model = $options['model'] ?? $this->defaultModel;
        if (empty($model)) {
            throw new \Exception("{$this->name} model not configured");
        }

        $maxTokens = $options['max_tokens'] ?? 500;
        $temperature = $options['temperature'] ?? 0.7;

        try {
            $response = Http::timeout($this->timeout)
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
                throw new \Exception("{$this->name} API error: " . $response->body());
            }

            $data = $response->json();
            $content = $data['choices'][0]['message']['content'] ?? '';

            if (empty($content)) {
                throw new \Exception("Empty response from {$this->name}");
            }

            return trim($content);
        } catch (\Throwable $e) {
            Log::error("{$this->name} API call failed", [
                'error' => $e->getMessage(),
                'provider' => $this->slug,
                'prompt_length' => strlen($prompt),
            ]);
            throw $e;
        }
    }

    public function healthCheck(): array
    {
        try {
            $start = microtime(true);
            $result = $this->generate('Hello', ['max_tokens' => 5]);
            $responseTime = round((microtime(true) - $start) * 1000, 2);

            return [
                'status' => 'ok',
                'response_time' => $responseTime,
                'model' => $this->defaultModel ?: 'unknown',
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
        return $this->slug;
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
            $response = Http::timeout($this->timeout)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $this->apiKey,
                ])
                ->get("{$this->baseUrl}/models");

            if ($response->successful()) {
                return $response->json('data', []);
            }
        } catch (\Throwable $e) {
            Log::warning("Failed to list models for {$this->name}", ['error' => $e->getMessage()]);
        }

        return [];
    }
}
