<?php

namespace App\Services;

use App\Models\ProviderApiKey;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Transkripsi audio via API cloud (tanpa Whisper/FFmpeg lokal).
 *
 * Provider: groq (gratis tier), openai (Whisper resmi), none
 */
class SpeechTranscriptionApiService
{
    public function isConfigured(): bool
    {
        return $this->provider() !== 'none' && $this->apiKey() !== '';
    }

    public function provider(): string
    {
        return strtolower((string) config('services.transcription.provider', 'groq'));
    }

    /**
     * Transkripsi file audio dari path disk.
     */
    public function transcribeFile(string $audioPath): string
    {
        if (! file_exists($audioPath) || ! $this->isConfigured()) {
            return '';
        }

        $mime = $this->guessMime($audioPath);
        $name = basename($audioPath) ?: 'voice.ogg';

        return $this->transcribeContents(file_get_contents($audioPath), $name, $mime);
    }

    /**
     * @return string Teks transkripsi atau string kosong jika gagal
     */
    public function transcribeContents(string $binary, string $filename = 'voice.ogg', ?string $mime = null): string
    {
        if ($binary === '' || ! $this->isConfigured()) {
            return '';
        }

        $provider = $this->provider();
        $url      = $provider === 'openai'
            ? 'https://api.openai.com/v1/audio/transcriptions'
            : 'https://api.groq.com/openai/v1/audio/transcriptions';

        $model = $provider === 'openai'
            ? config('services.transcription.openai.model', 'whisper-1')
            : config('services.transcription.groq.model', 'whisper-large-v3');

        try {
            $response = Http::timeout((int) config('services.transcription.timeout', 120))
                ->withToken($this->apiKey())
                ->attach('file', $binary, $filename, ['Content-Type' => $mime ?? 'audio/ogg'])
                ->post($url, [
                    'model'           => $model,
                    'language'        => 'id',
                    'response_format' => 'json',
                    'temperature'     => 0,
                ]);

            if (! $response->successful()) {
                Log::warning('Transkripsi API gagal', [
                    'provider' => $provider,
                    'status'   => $response->status(),
                    'body'     => mb_substr($response->body(), 0, 300),
                ]);

                return '';
            }

            $text = trim((string) ($response->json('text') ?? ''));

            if ($text !== '') {
                Log::info("Transkripsi API OK [{$provider}]", ['chars' => mb_strlen($text)]);
            }

            return $text;
        } catch (\Throwable $e) {
            Log::error('Transkripsi API error: ' . $e->getMessage(), ['provider' => $provider]);

            return '';
        }
    }

    private function apiKey(): string
    {
        $key = match ($this->provider()) {
            'openai' => (string) config('services.transcription.openai.key', ''),
            'groq'   => (string) config('services.transcription.groq.key', ''),
            default  => '',
        };

        if ($key !== '') {
            return $key;
        }

        // Fallback: cari key groq valid dari tabel provider_api_keys
        try {
            $dbKey = ProviderApiKey::where('provider', $this->provider())
                ->where('is_active', true)
                ->where('status', 'valid')
                ->orderBy('priority')
                ->first();

            if ($dbKey) {
                $decrypted = $dbKey->encrypted_key
                    ? \Illuminate\Support\Facades\Crypt::decryptString($dbKey->encrypted_key)
                    : ($dbKey->api_key_encrypted
                        ? \Illuminate\Support\Facades\Crypt::decryptString($dbKey->api_key_encrypted)
                        : null);

                if ($decrypted) {
                    Log::info("Transkripsi: fallback ke key dari database ({$this->provider()})");
                    return $decrypted;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Transkripsi: gagal baca key dari database', ['error' => $e->getMessage()]);
        }

        return '';
    }

    private function guessMime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'wav'  => 'audio/wav',
            'mp3'  => 'audio/mpeg',
            'm4a'  => 'audio/mp4',
            'webm' => 'audio/webm',
            default => 'audio/ogg',
        };
    }
}
