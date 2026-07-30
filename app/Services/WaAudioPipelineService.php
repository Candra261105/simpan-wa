<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Transkrip → ringkasan AI → cari jawaban DB → fallback AI sopan.
 */
class WaAudioPipelineService
{
    public function __construct(
        private readonly AudioTranscriptionService $transcription,
        private readonly \App\Services\AI\AIProviderManager $aiManager,
        private readonly WaAudioAnswerResolver $answerResolver,
    ) {}

    /**
     * @return array{
     *   transcription: string,
     *   summary: string,
     *   clarified: string,
     *   answer: ?string,
     *   source: ?string,
     *   score: float
     * }
     */
    public function process(
        User $user,
        Chat $chat,
        ?string $audioPath = null,
        ?string $existingTranscription = null,
        ?\App\Models\WhatsAppSession $session = null
    ): array {
        $wilayah = trim((string) ($user->wilayah ?? $chat->wilayah ?? 'PST BPS'));

        $transcript = trim((string) ($existingTranscription ?? ''));
        if ($transcript === '' && $audioPath && file_exists($audioPath)) {
            $raw = $this->transcription->transcribeOnly($audioPath, null);
            $transcript = trim((string) ($raw['transcription'] ?? ''));
        }

        if ($transcript === '') {
            return [
                'transcription' => '',
                'summary'       => 'Pesan suara diterima.',
                'clarified'     => '',
                'answer'        => null,
                'source'        => null,
                'score'         => 0.0,
            ];
        }

        $summary   = $this->summarizeTranscript($transcript, $chat->contact_name ?? '');
        $clarified = $this->clarifyQuestion($transcript, $summary);


        $resolved = $this->answerResolver->resolve(
            $user,
            $clarified,
            $wilayah,
            null,
            $transcript,
            $chat,
            $session
        );

        return [
            'transcription' => $transcript,
            'summary'       => $summary,
            'clarified'     => $clarified,
            'answer'        => $resolved['answer'] ?? null,
            'source'        => $resolved['source'] ?? null,
            'score'         => (float) ($resolved['score'] ?? 0),
        ];
    }

    public function summarizeTranscript(string $transcript, string $contactName = ''): string
    {
        $contact = $contactName ? " dari {$contactName}" : '';

        $raw = $this->aiManager->generateForUseCase(
            'analysis',
            "Transkripsi pesan suara WhatsApp{$contact}:\n\"{$transcript}\"\n\n"
            . "Ringkas dalam 1-2 kalimat Bahasa Indonesia (inti pertanyaan/permintaan pelanggan). "
            . 'Jawab HANYA ringkasan, tanpa sapaan.',
            ['max_tokens' => 250]
        );

        if ($raw !== '' && ! str_starts_with($raw, '⚠️')) {
            return trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);
        }

        return mb_substr($transcript, 0, 280);
    }

    public function clarifyQuestion(string $transcript, string $summary): string
    {
        $summary = trim($summary);
        if ($summary === '') {
            return $transcript;
        }

        if (mb_strlen($summary) >= mb_strlen($transcript) * 0.4) {
            return $summary;
        }

        return $summary . ' — ' . mb_substr($transcript, 0, 120);
    }

    /**
     * Setelah jawaban terkirim (manual TTS atau otomatis).
     */
    public function recordAnswer(
        string $userId,
        string $question,
        string $answer,
        ?string $contactNumber = null
    ): void {
        if ($answer === '') {
            return;
        }

    }
}
