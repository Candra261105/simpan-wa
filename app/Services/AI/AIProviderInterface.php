<?php

namespace App\Services\AI;

/**
 * Interface untuk semua AI Provider
 * Memastikan konsistensi API antar provider
 */
interface AIProviderInterface
{
    /**
     * Generate text response dari prompt
     * 
     * @param string $prompt The input prompt
     * @param array $options Additional options:
     *   - max_tokens: Maximum tokens to generate
     *   - temperature: Sampling temperature (0-1)
     *   - model: Specific model to use
     * @return string Generated text
     * @throws \Exception if generation fails
     */
    public function generate(string $prompt, array $options = []): string;

    /**
     * Health check untuk provider
     * 
     * @return array ['status' => 'ok'|'error', 'response_time' => float]
     */
    public function healthCheck(): array;

    /**
     * Get provider name
     * 
     * @return string Provider name (e.g., 'ollama', 'groq')
     */
    public function getName(): string;

    /**
     * Check if provider is available
     * 
     * @return bool True if provider can be used
     */
    public function isAvailable(): bool;

    /**
     * Get list of available models from this provider
     * 
     * @return array List of model names/identifiers
     */
    public function getAvailableModels(): array;
}
