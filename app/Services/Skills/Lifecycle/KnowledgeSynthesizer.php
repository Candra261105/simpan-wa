<?php

namespace App\Services\Skills\Lifecycle;

use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Models\Skills\AnswerFeedback;
use App\Models\Skills\ContextCache;
use App\Services\Skills\ContextExtractor;
use Illuminate\Support\Facades\Log;

class KnowledgeSynthesizer
{
    public function __construct(
        private readonly ContextExtractor $extractor,
    ) {}

    public function synthesizeFromSuccessfulAnswers(int $limit = 20): array
    {
        $stats = ['created' => 0, 'skipped' => 0, 'errors' => 0];

        $feedbacks = AnswerFeedback::where('was_helpful', true)
            ->whereNull('knowledge_item_id')
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        foreach ($feedbacks as $feedback) {
            try {
                if ($this->shouldSynthesize($feedback)) {
                    $existing = KnowledgeItem::where('question', $feedback->question)
                        ->orWhere(function ($q) use ($feedback) {
                            $q->where('answer', $feedback->answer);
                        })
                        ->first();

                    if ($existing) {
                        $existing->increment('frequency');
                        $stats['skipped']++;

                        continue;
                    }

                    $context = $this->extractor->extract($feedback->question);
                    $chat = Chat::find($feedback->chat_id);

                    KnowledgeItem::create([
                        'question' => mb_substr($feedback->question, 0, 500),
                        'answer' => $feedback->answer,
                        'category' => $context->intent ?? 'synthesized',
                        'wilayah' => $chat?->wilayah,
                        'source_chat_ids' => [$feedback->chat_id, $feedback->answer_chat_id],
                        'frequency' => 1,
                        'ai_generated' => true,
                        'verified' => false,
                        'is_active' => true,
                        'metadata' => [
                            'synthesized_from' => 'feedback',
                            'feedback_id' => $feedback->id,
                            'synthesized_at' => now()->toIso8601String(),
                        ],
                    ]);

                    $latest = KnowledgeItem::orderByDesc('created_at')->first();
                    if ($latest) {
                        $feedback->update(['knowledge_item_id' => $latest->id]);
                    }
                    $stats['created']++;
                }
            } catch (\Throwable $e) {
                Log::warning('[KnowledgeSynthesizer] Error: '.$e->getMessage());
                $stats['errors']++;
            }
        }

        return $stats;
    }

    public function synthesizeFromHighFrequencyContexts(int $minFrequency = 5, int $limit = 10): array
    {
        $stats = ['created' => 0, 'skipped' => 0];

        $contexts = ContextCache::where('frequency', '>=', $minFrequency)
            ->orderByDesc('frequency')
            ->limit($limit)
            ->get();

        foreach ($contexts as $ctx) {
            try {
                $existing = KnowledgeItem::where('question', 'like', '%'.mb_substr($ctx->question_sample, 0, 50).'%')
                    ->first();

                if ($existing) {
                    $stats['skipped']++;

                    continue;
                }

                $relatedChats = Chat::where('direction', 'inbound')
                    ->textSearch(mb_substr((string) $ctx->question_sample, 0, 120))
                    ->whereNotNull('replied_to_id')
                    ->limit(3)
                    ->get();

                $answers = [];
                foreach ($relatedChats as $chat) {
                    $answer = Chat::find($chat->replied_to_id);
                    if ($answer && mb_strlen($answer->message ?? '') >= 20) {
                        $answers[$answer->message] = true;
                    }
                }

                if (! empty($answers)) {
                    $bestAnswer = array_key_first($answers);

                    KnowledgeItem::create([
                        'question' => mb_substr($ctx->question_sample, 0, 500),
                        'answer' => $bestAnswer,
                        'category' => $ctx->intent ?? 'synthesized',
                        'wilayah' => $ctx->wilayah,
                        'frequency' => $ctx->frequency,
                        'ai_generated' => true,
                        'verified' => false,
                        'is_active' => true,
                        'metadata' => [
                            'synthesized_from' => 'high_frequency_context',
                            'context_cache_id' => $ctx->id,
                            'synthesized_at' => now()->toIso8601String(),
                        ],
                    ]);
                    $stats['created']++;
                } else {
                    $stats['skipped']++;
                }

            } catch (\Throwable $e) {
                Log::warning('[KnowledgeSynthesizer] context error: '.$e->getMessage());
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    public function synthesizeFromChatReplies(int $limit = 50): array
    {
        $stats = ['created' => 0, 'skipped' => 0];

        $pairs = Chat::where('direction', 'inbound')
            ->whereNotNull('replied_to_id')
            ->where('created_at', '>=', now()->subDays(1))
            ->limit($limit)
            ->get();

        foreach ($pairs as $inbound) {
            try {
                $outbound = Chat::find($inbound->replied_to_id);
                if (! $outbound || mb_strlen($outbound->message ?? '') < 20) {
                    $stats['skipped']++;

                    continue;
                }

                $question = $inbound->transcription ?? $inbound->message ?? '';
                $answer = $outbound->message ?? '';

                if (mb_strlen($question) < 5) {
                    $stats['skipped']++;

                    continue;
                }

                $existing = KnowledgeItem::where('question', $question)
                    ->orWhere(function ($q) use ($question, $answer) {
                        $q->where('question', 'like', '%'.mb_substr($question, 0, 30).'%')
                            ->where('answer', $answer);
                    })
                    ->first();

                if ($existing) {
                    $existing->increment('frequency');
                    $stats['skipped']++;

                    continue;
                }

                KnowledgeItem::create([
                    'question' => mb_substr($question, 0, 500),
                    'answer' => $answer,
                    'wilayah' => $inbound->wilayah,
                    'source_chat_ids' => [$inbound->id, $outbound->id],
                    'frequency' => 1,
                    'ai_generated' => true,
                    'verified' => false,
                    'is_active' => true,
                    'metadata' => [
                        'synthesized_from' => 'chat_reply',
                        'synthesized_at' => now()->toIso8601String(),
                    ],
                ]);
                $stats['created']++;

            } catch (\Throwable $e) {
                Log::warning('[KnowledgeSynthesizer] chat reply error: '.$e->getMessage());
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    private function shouldSynthesize(AnswerFeedback $feedback): bool
    {
        if (mb_strlen($feedback->question) < 5) {
            return false;
        }
        if (mb_strlen($feedback->answer) < 10) {
            return false;
        }

        $skipPatterns = [
            'terima kasih', 'makasih', 'ya', 'ok', 'oke', 'siap',
            'baik', 'baiklah', 'siap pak', 'selamat',
        ];

        $lowerQuestion = mb_strtolower($feedback->question);
        foreach ($skipPatterns as $pattern) {
            if ($lowerQuestion === $pattern) {
                return false;
            }
        }

        return true;
    }
}
