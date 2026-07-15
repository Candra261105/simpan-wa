<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\User;
use App\Models\WhatsAppSession;
use Illuminate\Support\Facades\Log;

/**
 * Prioritas jawaban audio:
 * 1. Knowledge AI
 */
class WaAudioAnswerResolver
{
    public function __construct(
        private readonly WaCustomerAiService $waAi,
    ) {}

    /**
     * @return array{answer: ?string, source: ?string, score: float}
     */
    public function resolve(
        User $user,
        string $questionText,
        string $wilayah,
        ?string $contactKey = null,
        ?string $rawTranscript = null,
        ?Chat $chat = null,
        ?WhatsAppSession $session = null
    ): array {
        $questionText = trim($questionText);
        $rawTranscript  = trim((string) $rawTranscript);

        if ($questionText === '' && $rawTranscript === '') {
            return ['answer' => null, 'source' => null, 'score' => 0.0];
        }

        $probe = $questionText !== '' ? $questionText : $rawTranscript;

        // Prioritas 1 — knowledge / AI pelanggan
        $ai = $this->waAi->answerFromTranscript($probe, $wilayah, $rawTranscript ?: $probe);
        if ($ai !== '') {
            Log::info('Audio WA: jawaban dari knowledge AI');

            return ['answer' => $ai, 'source' => 'knowledge_ai', 'score' => 0.0];
        }

        return ['answer' => null, 'source' => null, 'score' => 0.0];
    }
}
