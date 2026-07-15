<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Groq Provider - Ultra-fast AI inference
 * API: https://console.groq.com/docs/quickstart
 * OpenAI-compatible API
 */
class GroqProvider implements AIProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://api.groq.com/openai/v1';
    private string $model;

    public function __construct()
    {
        $this->apiKey = config('ai.groq.api_key', '');
        $this->model = config('ai.groq.model', 'llama-3.3-70b-versatile');
    }

    public function generate(string $prompt, array $options = []): string
    {
        // Prioritas 1: API key dari options (database), Priority 2: dari config
        $apiKey = $options['api_key'] ?? config('ai.groq.api_key', $this->apiKey);
        
        if (empty($apiKey)) {
            throw new \Exception('Groq API key not configured');
        }

        $model = $options['model'] ?? $this->model;
        $maxTokens = $options['max_tokens'] ?? 500;
        $temperature = $options['temperature'] ?? 0.7;

        try {
            $response = Http::timeout((int) config('ai.groq.timeout', 12))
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
                throw new \Exception("Groq API error: " . $response->body());
            }

            $data = $response->json();
            $content = $data['choices'][0]['message']['content'] ?? '';

            if (empty($content)) {
                throw new \Exception('Empty response from Groq');
            }

            return trim($content);
        } catch (\Throwable $e) {
            Log::error('Groq API call failed', [
                'error' => $e->getMessage(),
                'prompt_length' => strlen($prompt),
            ]);
            throw $e;
        }
    }

    public function healthCheck(): array
    {
        $apiKey = config('ai.groq.api_key', $this->apiKey);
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
        return 'groq';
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
        return $this->listModels();
    }

    /**
     * List available Groq models
     */
    public function listModels(): array
    {
        try {
            $apiKey = config('ai.groq.api_key', $this->apiKey);
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                ])
                ->get("{$this->baseUrl}/models");

            if ($response->successful()) {
                return $response->json('data', []);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to list Groq models', ['error' => $e->getMessage()]);
        }

        return [];
    }
}
