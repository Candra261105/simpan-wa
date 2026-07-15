<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OllamaService
{
    private string $baseUrl;

    private string $model;

    public function __construct(
        private readonly GroqService $groq,
    ) {
        $this->baseUrl = config('ai.ollama.base_url', 'http://127.0.0.1:11434');
        $this->model   = config('ai.ollama.model', 'llama3.2:3b');
    }

    private function aiProvider(): string
    {
        return strtolower((string) config('ai.provider', 'auto'));
    }

    private function preferGroq(): bool
    {
        if (! $this->groq->isConfigured()) {
            return false;
        }

        return $this->aiProvider() === 'groq'
            || ($this->aiProvider() === 'auto' && ! $this->isRunning());
    }

    private function groqFallback(string $method, array $args): string
    {
        if (! $this->groq->isConfigured()) {
            return '';
        }

        return match ($method) {
            'chat'     => $this->groq->chat(...$args),
            'generate' => $this->groq->generate(...$args),
            default    => '',
        };
    }

    /**
     * Opsi tanpa batas token/waktu untuk generate & chat.
     */
    private function unlimitedOptions(float $temperature = 0.7): array
    {
        return [
            'temperature' => $temperature,
            'num_predict' => -1,
            'num_ctx'     => (int) config('ai.ollama.num_ctx', 32768),
            'num_gpu'     => (int) config('ai.ollama.num_gpu', 999),
            'num_thread'  => (int) config('ai.ollama.num_thread', 8),
            'repeat_penalty' => 1.1,
        ];
    }

    public function chat(array $messages, ?string $systemPrompt = null): string
    {
        if ($this->preferGroq()) {
            $groq = $this->groq->chat($messages, $systemPrompt);

            return $groq !== '' ? $groq : '⚠️ Groq tidak dapat dijangkau. Periksa GROQ_API_KEY di .env.';
        }

        try {
            $payloadMessages = $messages;
            if ($systemPrompt) {
                $payloadMessages = array_merge(
                    [['role' => 'system', 'content' => $systemPrompt]],
                    $messages
                );
            }

            $response = Http::timeout(120)
                ->connectTimeout(5)
                ->retry(1, 2000)
                ->post("{$this->baseUrl}/api/chat", [
                    'model'    => $this->model,
                    'messages' => $payloadMessages,
                    'stream'   => false,
                    'options'  => $this->unlimitedOptions(),
                ]);

            if ($response->successful()) {
                $content = trim((string) $response->json('message.content', ''));

                return $content !== '' ? $content : '⚠️ AI tidak memberikan jawaban.';
            }

            Log::warning('OLLAMA CHAT fallback Groq', [
                'status' => $response->status(),
                'body'   => mb_substr($response->body(), 0, 200),
            ]);

            $groq = $this->groqFallback('chat', [$messages, $systemPrompt]);

            return $groq !== '' ? $groq : '⚠️ AI tidak tersedia (Ollama/Groq).';
        } catch (\Throwable $e) {
            Log::warning('OLLAMA CHAT ERROR → Groq', ['message' => $e->getMessage()]);

            $groq = $this->groqFallback('chat', [$messages, $systemPrompt]);

            if ($groq !== '') {
                return $groq;
            }

            return '⚠️ AI tidak dapat dijangkau.';
        }
    }

    /**
     * Streaming SSE ke browser — tanpa batas panjang respons.
     */
    public function chatStream(array $messages, ?string $systemPrompt = null): StreamedResponse
    {
        if ($systemPrompt) {
            array_unshift($messages, [
                'role'    => 'system',
                'content' => $systemPrompt,
            ]);
        }

        $payload = json_encode([
            'model'    => $this->model,
            'messages' => $messages,
            'stream'   => true,
            'options'  => $this->unlimitedOptions(),
        ]);

        return new StreamedResponse(function () use ($payload) {
            $ch = curl_init("{$this->baseUrl}/api/chat");
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_TIMEOUT        => 0,
                CURLOPT_CONNECTTIMEOUT => 0,
                CURLOPT_WRITEFUNCTION  => function ($ch, $data) {
                    $lines = explode("\n", $data);
                    foreach ($lines as $line) {
                        $line = trim($line);
                        if ($line === '') {
                            continue;
                        }
                        $json = json_decode($line, true);
                        if (! $json) {
                            continue;
                        }
                        $chunk = $json['message']['content'] ?? '';
                        if ($chunk !== '') {
                            echo 'data: ' . json_encode(['chunk' => $chunk]) . "\n\n";
                            if (ob_get_level() > 0) {
                                ob_flush();
                            }
                            flush();
                        }
                        if (! empty($json['done'])) {
                            echo "data: [DONE]\n\n";
                            if (ob_get_level() > 0) {
                                ob_flush();
                            }
                            flush();
                        }
                    }

                    return strlen($data);
                },
            ]);
            curl_exec($ch);
            curl_close($ch);
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
        ]);
    }

    public function generate(string $prompt): string
    {
        if ($this->preferGroq()) {
            return $this->groq->generate($prompt) ?: '';
        }

        try {
            $response = Http::timeout(120)
                ->connectTimeout(5)
                ->retry(1, 2000)
                ->post("{$this->baseUrl}/api/generate", [
                    'model'   => $this->model,
                    'prompt'  => $prompt,
                    'stream'  => false,
                    'options' => $this->unlimitedOptions(0.5),
                ]);

            if ($response->successful()) {
                return trim($response->json('response', ''));
            }

            return $this->groqFallback('generate', [$prompt]);
        } catch (\Throwable $e) {
            Log::warning('OLLAMA GENERATE → Groq', ['message' => $e->getMessage()]);

            $groq = $this->groqFallback('generate', [$prompt]);

            if ($groq !== '') {
                return $groq;
            }

            // Tertiary fallback: log error and return empty string
            Log::error('OLLAMA GENERATE failed, no further fallbacks available', ['error' => $e->getMessage()]);
            return '';
        }
    }

    public function analyzeSentiment(string $text): string
    {
        try {
            $prompt = "Analisis sentimen pesan berikut. Jawab HANYA: positif, negatif, atau netral.\n\nPesan:\n{$text}";
            $result = strtolower(trim($this->generate($prompt)));

            if (str_contains($result, 'positif')) {
                return 'positif';
            }
            if (str_contains($result, 'negatif')) {
                return 'negatif';
            }

            return 'netral';
        } catch (\Throwable) {
            return 'netral';
        }
    }

    public function answerQuestion(
        string $question,
        string $wilayah = 'Kepulauan Bangka Belitung',
        bool $strict = false
    ): string {
        $systemPrompt = "Kamu adalah AI Assistant resmi PST BPS {$wilayah}.\n"
            . "Jawab langsung isi pertanyaan pelanggan tentang data statistik, sensus, inflasi, atau layanan PST.\n"
            . "Jangan menolak atau menjelaskan bahwa Anda tidak bisa menyapa — langsung jawab substansi pertanyaan.\n"
            . "Jangan mulai dengan halo/salam/maaf kecuali relevan.\n"
            . "Jangan mengarang angka; jika tidak yakin, arahkan ke website BPS resmi.\n"
            . "Bahasa Indonesia, singkat, sopan, faktual.";

        if ($strict) {
            $systemPrompt .= "\nBaca konteks kata per kata. Jika di luar cakupan PST/BPS, jelaskan singkat batasan layanan tanpa basa-basi.";
        }

        return $this->chat([['role' => 'user', 'content' => $question]], $systemPrompt);
    }

    public function summarizeAudioTranscription(string $rawTranscription, string $contactName = ''): string
    {
        $contact = $contactName ? "dari {$contactName}" : 'dari pengguna';

        return $this->generate(
            "Transkripsi audio {$contact}:\n{$rawTranscription}\n\n"
            . "Ringkas, perbaiki, format: RINGKASAN / JENIS / PESAN_BERSIH"
        );
    }

    public function isRunning(): bool
    {
        if ($this->aiProvider() === 'groq') {
            return $this->groq->isConfigured();
        }

        try {
            $response = Http::timeout(5)->get("{$this->baseUrl}/api/tags");
            if (! $response->successful()) {
                return $this->groq->isConfigured();
            }

            $names     = collect($response->json('models', []))->pluck('name');
            $modelBase = explode(':', $this->model)[0];

            return $names->contains(fn ($n) => $n === $this->model
                || str_starts_with((string) $n, $modelBase . ':'));
        } catch (\Throwable) {
            return $this->groq->isConfigured();
        }
    }

    public function currentModel(): string
    {
        return $this->model;
    }
}
