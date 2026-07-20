<?php

namespace App\Listeners\Skills;

use App\Events\Skills\AnswerFeedbackRegistered;
use App\Models\Skills\AnswerFeedback;
use Illuminate\Support\Facades\Log;

class UpdateSkillWeights
{
    public function handle(AnswerFeedbackRegistered $event): void
    {
        try {
            AnswerFeedback::create([
                'chat_id' => $event->question->id,
                'answer_chat_id' => $event->answer->id,
                'skill_used' => 'event_' . $event->method,
                'question' => $event->question->message ?? $event->question->transcription ?? '',
                'answer' => $event->answer->message ?? '',
                'was_helpful' => $event->wasHelpful,
                'auto_detected' => true,
                'detection_method' => $event->method,
                'metadata' => [
                    'source' => 'answer_feedback_event',
                ],
            ]);

        } catch (\Throwable $e) {
            Log::warning('[UpdateSkillWeights] Error: ' . $e->getMessage());
        }
    }
}
