<?php

namespace App\Services\AI;

use App\Services\OllamaService;
use Illuminate\Support\Facades\Log;

/**
 * Ollama Provider - Local AI model
 * Fast, no API costs, privacy-friendly
 */
class OllamaProvider implements AIProviderInterface
{
    public function __construct(
        private readonly OllamaService $ollama
    ) {}

    public function generate(string $prompt, array $options = []): string
    {
        return $this->ollama->generate($prompt, $options);
    }

    public function healthCheck(): array
    {
        $start = microtime(true);
        
        try {
            // Try a simple generation
            $result = $this->ollama->generate('Test', ['max_tokens' => 5]);
            $responseTime = round((microtime(true) - $start) * 1000, 2); // ms
            
            return [
                'status' => 'ok',
                'response_time' => $responseTime,
                'model' => config('ai.ollama.model', 'llama3.2:3b'),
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
        return 'ollama';
    }

    public function isAvailable(): bool
    {
        try {
            $this->ollama->generate('ping', ['max_tokens' => 1]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getAvailableModels(): array
    {
        try {
            $response = \Illuminate\Support\Facades\Http::timeout(120)
                ->get(config('ai.ollama.base_url', 'http://localhost:11434') . '/api/tags');

            if ($response->successful()) {
                $models = $response->json('models', []);
                return array_map(fn($m) => [
                    'id' => $m['name'],
                    'name' => $m['name'],
                    'size' => $m['size'] ?? 0,
                ], $models);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to list Ollama models', ['error' => $e->getMessage()]);
        }

        return [];
    }
}
