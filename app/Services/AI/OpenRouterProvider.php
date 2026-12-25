<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * OpenRouter Provider - Access to multiple latest AI models
 * API: https://openrouter.ai/docs
 * Supports: GPT-4, Claude, Gemini, Llama, and many more
 * Automatically uses newest models available
 */
class OpenRouterProvider implements AIProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://openrouter.ai/api/v1';
    private string $model;

    public function __construct()
    {
        $this->apiKey = config('ai.openrouter.api_key', '');
        // Default to auto-select best model, or use configured model
        $this->model = config('ai.openrouter.model', 'openai/gpt-4o-mini');
    }

    public function generate(string $prompt, array $options = []): string
    {
        // Prioritas 1: API key dari options (database), Priority 2: dari config
        $apiKey = $options['api_key'] ?? config('ai.openrouter.api_key', $this->apiKey);
        
        if (empty($apiKey)) {
            throw new \Exception('OpenRouter API key not configured');
        }

        $model = $options['model'] ?? $this->model;
        $maxTokens = $options['max_tokens'] ?? 500;
        $temperature = $options['temperature'] ?? 0.7;

        try {
            $response = Http::timeout((int) config('ai.openrouter.timeout', 12))
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                    'HTTP-Referer' => config('app.url', 'http://localhost'),
                    'X-Title' => 'Cortex PST BPS',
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
                throw new \Exception("OpenRouter API error: " . $response->body());
            }

            $data = $response->json();
            $content = $data['choices'][0]['message']['content'] ?? '';

            if (empty($content)) {
                throw new \Exception('Empty response from OpenRouter');
            }

            return trim($content);
        } catch (\Throwable $e) {
            Log::error('OpenRouter API call failed', [
                'error' => $e->getMessage(),
                'model' => $model,
                'prompt_length' => strlen($prompt),
            ]);
            throw $e;
        }
    }

    public function healthCheck(): array
    {
        $apiKey = config('ai.openrouter.api_key', $this->apiKey);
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
        return 'openrouter';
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
     * List available models from OpenRouter
     * Returns latest and most popular models
     */
    public function listModels(): array
    {
        try {
            $apiKey = config('ai.openrouter.api_key', $this->apiKey);
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                ])
                ->get("{$this->baseUrl}/models");

            if ($response->successful()) {
                $models = $response->json('data', []);
                
                // Sort by newest first
                usort($models, function($a, $b) {
                    $aDate = strtotime($a['created'] ?? '0');
                    $bDate = strtotime($b['created'] ?? '0');
                    return $bDate - $aDate;
                });

                return $models;
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to list OpenRouter models', ['error' => $e->getMessage()]);
        }

        return [];
    }

    /**
     * Get recommended models for different tasks
     */
    public function getRecommendedModels(): array
    {
        return [
            'fast' => 'openai/gpt-4o-mini', // Fast and cheap
            'balanced' => 'anthropic/claude-3.5-sonnet', // Best quality/speed
            'powerful' => 'openai/gpt-4o', // Most capable
            'free' => 'meta-llama/llama-3.1-8b-instruct:free', // Free tier
        ];
    }
}
