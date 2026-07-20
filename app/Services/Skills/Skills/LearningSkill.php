<?php

namespace App\Services\Skills\Skills;

use App\Models\Chat;
use App\Models\Skills\AnswerFeedback;
use App\Models\Skills\ContextCache;
use App\Services\Skills\ContextBag;
use App\Services\Skills\ContextExtractor;
use App\Services\Skills\SkillInterface;
use App\Services\Skills\SkillResult;
use App\Services\RepeatedQuestionRecorder;
use Illuminate\Support\Facades\Log;

class LearningSkill
{
    private const POSITIVE_KEYWORDS = [
        'terima kasih', 'makasih', 'bermanfaat', 'jelas', 'paham',
        'mengerti', 'ok', 'oke', 'siap', 'mantap', 'lengkap',
        'terimakasih', 'thanks', 'thank you',
    ];

    private const NEGATIVE_PATTERNS = [
        'bukan itu', 'salah', 'tidak sesuai', 'lain', 'bukan maksud',
        'bukan', 'nggak', 'gak', 'salah lagi', 'tidak membantu',
        'tidak benar', 'kurang tepat',
    ];

    public function __construct(
        private readonly ContextExtractor $extractor,
        private readonly RepeatedQuestionRecorder $recorder,
    ) {}

    public function processInbound(Chat $chat): void
    {
        try {
            $question = trim($chat->transcription ?? $chat->message ?? '');
            if (mb_strlen($question) < 4) return;

            $context = $this->extractor->extract($question, $chat->wilayah);

            $existing = ContextCache::where('question_hash', $context->questionHash)
                ->where(function ($q) use ($chat) {
                    if ($chat->wilayah) {
                        $q->where('wilayah', $chat->wilayah)
                          ->orWhereNull('wilayah');
                    }
                })
                ->first();

            if ($existing) {
                $existing->increment('frequency');
                $existing->update(['question_sample' => mb_substr($question, 0, 500)]);
            } else {
                ContextCache::create([
                    'question_hash' => $context->questionHash,
                    'question_sample' => mb_substr($question, 0, 500),
                    'year' => $context->year,
                    'location' => !empty($context->locations) ? $context->locations[0] : null,
                    'topics' => $context->topics,
                    'intent' => $context->intent,
                    'wilayah' => $chat->wilayah,
                    'matched_answer_ids' => [],
                    'frequency' => 1,
                ]);
            }

            $this->detectFeedbackFromReask($chat, $context);

        } catch (\Throwable $e) {
            Log::warning('[LearningSkill] processInbound error: ' . $e->getMessage());
        }
    }

    public function processAnswer(Chat $answer, Chat $question): void
    {
        try {
            $answerText = trim($answer->message ?? '');
            $questionText = trim($question->transcription ?? $question->message ?? '');

            if (mb_strlen($questionText) < 4 || mb_strlen($answerText) < 5) return;

            $context = $this->extractor->extract($questionText, $question->wilayah);

            ContextCache::where('question_hash', $context->questionHash)
                ->where(function ($q) use ($question) {
                    if ($question->wilayah) {
                        $q->where('wilayah', $question->wilayah)
                          ->orWhereNull('wilayah');
                    }
                })
                ->each(function (ContextCache $cache) use ($answer) {
                    $ids = $cache->matched_answer_ids ?? [];
                    if (!in_array($answer->id, $ids)) {
                        $ids[] = $answer->id;
                        $cache->update(['matched_answer_ids' => array_slice($ids, -50)]);
                    }
                });

            if ($answer->user_id) {
                $this->recorder->record(
                    $answer->user_id,
                    $questionText,
                    $answerText,
                    $question->contact_number
                );
            }

        } catch (\Throwable $e) {
            Log::warning('[LearningSkill] processAnswer error: ' . $e->getMessage());
        }
    }

    public function autoDetectFeedback(Chat $inbound, ?Chat $previousAnswer = null): void
    {
        try {
            $msg = mb_strtolower(trim($inbound->transcription ?? $inbound->message ?? ''));
            if (mb_strlen($msg) < 3) return;

            $isPositive = false;
            $isNegative = false;

            foreach (self::POSITIVE_KEYWORDS as $kw) {
                if (str_contains($msg, $kw)) {
                    $isPositive = true;
                    break;
                }
            }

            foreach (self::NEGATIVE_PATTERNS as $pattern) {
                if (str_contains($msg, $pattern)) {
                    $isNegative = true;
                    break;
                }
            }

            if ($isPositive || $isNegative) {
                $previousOutbound = $previousAnswer ?? Chat::where('contact_number', $inbound->contact_number)
                    ->where('direction', 'outbound')
                    ->where('timestamp', '<', $inbound->timestamp)
                    ->orderByDesc('timestamp')
                    ->first();

                if ($previousOutbound) {
                    $prevInbound = $previousOutbound->repliedTo
                        ?? Chat::where('contact_number', $inbound->contact_number)
                            ->where('direction', 'inbound')
                            ->where('timestamp', '<', $previousOutbound->timestamp)
                            ->orderByDesc('timestamp')
                            ->first();

                    AnswerFeedback::create([
                        'chat_id' => $prevInbound?->id,
                        'answer_chat_id' => $previousOutbound->id,
                        'skill_used' => 'auto_detected',
                        'question' => $prevInbound?->message ?? '(unknown)',
                        'answer' => $previousOutbound->message,
                        'was_helpful' => $isPositive,
                        'auto_detected' => true,
                        'detection_method' => $isPositive ? 'positive_keyword' : 'negative_pattern',
                        'metadata' => [
                            'feedback_message' => $msg,
                            'detected_keyword' => $isPositive
                                ? $this->findFirstMatch($msg, self::POSITIVE_KEYWORDS)
                                : $this->findFirstMatch($msg, self::NEGATIVE_PATTERNS),
                        ],
                    ]);
                }
            }

        } catch (\Throwable $e) {
            Log::warning('[LearningSkill] autoDetectFeedback error: ' . $e->getMessage());
        }
    }

    private function detectFeedbackFromReask(Chat $chat, ContextBag $context): void
    {
        try {
            $recentAnswers = Chat::where('contact_number', $chat->contact_number)
                ->where('direction', 'outbound')
                ->where('timestamp', '<', $chat->timestamp)
                ->where('timestamp', '>=', $chat->timestamp->copy()->subHours(2))
                ->orderByDesc('timestamp')
                ->take(3)
                ->get(['id', 'message', 'replied_to_id', 'timestamp']);

            foreach ($recentAnswers as $answer) {
                if (!$answer->replied_to_id) continue;

                $previousQuestion = Chat::find($answer->replied_to_id);
                if (!$previousQuestion) continue;

                $prevNorm = $this->extractor->normalize($previousQuestion->message ?? '');
                $currNorm = $context->normalized;

                similar_text($prevNorm, $currNorm, $similarity);

                if ($similarity > 65) {
                    AnswerFeedback::create([
                        'chat_id' => $previousQuestion->id,
                        'answer_chat_id' => $answer->id,
                        'skill_used' => 'reask_detected',
                        'question' => $previousQuestion->message,
                        'answer' => $answer->message,
                        'was_helpful' => false,
                        'auto_detected' => true,
                        'detection_method' => 'reask',
                        'notes' => 'Pelanggan mengirim pertanyaan serupa setelah dijawab',
                        'metadata' => [
                            'similarity' => round($similarity, 1),
                            'reask_message' => $chat->message,
                        ],
                    ]);
                    break;
                }
            }

        } catch (\Throwable $e) {
            Log::warning('[LearningSkill] detectFeedbackFromReask error: ' . $e->getMessage());
        }
    }

    private function findFirstMatch(string $text, array $keywords): ?string
    {
        foreach ($keywords as $kw) {
            if (str_contains($text, $kw)) return $kw;
        }
        return null;
    }
}
