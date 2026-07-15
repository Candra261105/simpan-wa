<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Chat & generate via Groq OpenAI-compatible API (fallback / pengganti Ollama).
 */
class GroqService
{
    private string $apiKey;

    private string $model;

    private string $baseUrl = 'https://api.groq.com/openai/v1';

    public function __construct()
    {
        $this->apiKey = trim((string) config('ai.groq.api_key', ''));
        $this->model  = (string) config('ai.groq.model', 'llama-3.3-70b-versatile');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function chat(array $messages, ?string $systemPrompt = null, float $temperature = 0.7): string
    {
        if (! $this->isConfigured()) {
            return '';
        }

        if ($systemPrompt) {
            array_unshift($messages, [
                'role'    => 'system',
                'content' => $systemPrompt,
            ]);
        }

        try {
            $response = Http::timeout((int) config('ai.groq.timeout', 60))
                ->withToken($this->apiKey)
                ->post("{$this->baseUrl}/chat/completions", [
                    'model'       => $this->model,
                    'messages'    => $messages,
                    'temperature' => $temperature,
                ]);

            if (! $response->successful()) {
                Log::warning('GROQ CHAT ERROR', [
                    'status' => $response->status(),
                    'body'   => mb_substr($response->body(), 0, 400),
                ]);

                return '';
            }

            return trim((string) $response->json('choices.0.message.content', ''));
        } catch (\Throwable $e) {
            Log::error('GROQ CHAT EXCEPTION', ['message' => $e->getMessage()]);

            return '';
        }
    }

    public function generate(string $prompt, float $temperature = 0.5): string
    {
        return $this->chat([['role' => 'user', 'content' => $prompt]], null, $temperature);
    }
}
