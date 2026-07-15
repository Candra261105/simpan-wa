<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Gemini Provider - Google's Gemini AI
 * API: https://ai.google.dev/docs
 * Reliable, powerful, multimodal capabilities
 */
class GeminiProvider implements AIProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
    private string $model;

    public function __construct()
    {
        $this->apiKey = config('ai.gemini.api_key', '');
        $this->model = config('ai.gemini.model', 'gemini-1.5-flash');
    }

    public function generate(string $prompt, array $options = []): string
    {
        $apiKey = $options['api_key'] ?? config('ai.gemini.api_key', $this->apiKey);
        if (empty($apiKey)) {
            throw new \Exception('Gemini API key not configured');
        }

        $model = $options['model'] ?? $this->model;
        $maxTokens = $options['max_tokens'] ?? 500;
        $temperature = $options['temperature'] ?? 0.7;

        try {
            $body = [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => $temperature,
                    'maxOutputTokens' => $maxTokens,
                ],
            ];
            if (!empty($options['system'])) {
                $body['systemInstruction'] = ['parts' => [['text' => $options['system']]]];
            }
            $response = Http::timeout((int) config('ai.gemini.timeout', 12))
                ->post("{$this->baseUrl}/models/{$model}:generateContent?key={$apiKey}", $body);

            if ($response->failed()) {
                throw new \Exception("Gemini API error: " . $response->body());
            }

            $data = $response->json();
            
            // Gemini response structure: candidates[0].content.parts[0].text
            $content = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

            if (empty($content)) {
                throw new \Exception('Empty response from Gemini');
            }

            return trim($content);
        } catch (\Throwable $e) {
            Log::error('Gemini API call failed', [
                'error' => $e->getMessage(),
                'prompt_length' => strlen($prompt),
            ]);
            throw $e;
        }
    }

    public function healthCheck(): array
    {
        $apiKey = config('ai.gemini.api_key', $this->apiKey);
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
        return 'gemini';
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
     * List available Gemini models
     */
    public function listModels(): array
    {
        try {
            $apiKey = config('ai.gemini.api_key', $this->apiKey);
            $response = Http::timeout(10)
                ->get("{$this->baseUrl}/models", [
                    'key' => $apiKey,
                ]);

            if ($response->successful()) {
                return $response->json('models', []);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to list Gemini models', ['error' => $e->getMessage()]);
        }

        return [];
    }
}
