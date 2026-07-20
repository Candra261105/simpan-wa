<?php

namespace App\Services\Skills\Lifecycle;

use App\Models\Chat;
use App\Models\Skills\ContextCache;
use App\Services\Skills\SkillOrchestrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AILifecycleManager
{
    private const STATE_CACHE_KEY = 'ai_lifecycle_state';

    public function __construct(
        private readonly AIVitalStats $stats,
        private readonly KnowledgeSynthesizer $synthesizer,
        private readonly SelfTuningEngine $tuner,
        private readonly SkillOrchestrator $orchestrator,
    ) {}

    public function heartbeat(): array
    {
        $state = $this->getState();
        $state['total_heartbeats'] = ($state['total_heartbeats'] ?? 0) + 1;
        $state['last_heartbeat'] = now()->toIso8601String();

        $report = [
            'heartbeat' => $state['total_heartbeats'],
            'timestamp' => $state['last_heartbeat'],
            'actions' => [],
        ];

        $lastMinute = $state['last_minute'] ?? null;
        if (!$lastMinute || now()->diffInMinutes($lastMinute) >= 1) {
            $report['actions'][] = $this->tickMinute();
            $state['last_minute'] = now()->toIso8601String();
        }

        $lastHour = $state['last_hour'] ?? null;
        if (!$lastHour || now()->diffInHours($lastHour) >= 1) {
            $report['actions'][] = $this->tickHour();
            $state['last_hour'] = now()->toIso8601String();
        }

        $lastDay = $state['last_day'] ?? null;
        if (!$lastDay || now()->diffInDays($lastDay) >= 1) {
            $report['actions'][] = $this->tickDay();
            $state['last_day'] = now()->toIso8601String();
        }

        $lastWeek = $state['last_week'] ?? null;
        if (!$lastWeek || now()->diffInWeeks($lastWeek) >= 1) {
            $report['actions'][] = $this->tickWeek();
            $state['last_week'] = now()->toIso8601String();
        }

        $lastMonth = $state['last_month'] ?? null;
        if (!$lastMonth || now()->diffInMonths($lastMonth) >= 1) {
            $report['actions'][] = $this->tickMonth();
            $state['last_month'] = now()->toIso8601String();
        }

        $this->saveState($state);
        $this->stats->recordHeartbeat();

        return $report;
    }

    public function tickSecond(Chat $chat): void
    {
        try {
            $context = app(\App\Services\Skills\ContextExtractor::class)->extract(
                $chat->transcription ?? $chat->message ?? '',
                $chat->wilayah
            );

            $cache = ContextCache::firstOrCreate(
                ['question_hash' => $context->questionHash],
                [
                    'question_sample' => mb_substr($chat->transcription ?? $chat->message ?? '', 0, 500),
                    'year' => $context->year,
                    'location' => !empty($context->locations) ? $context->locations[0] : null,
                    'topics' => $context->topics,
                    'intent' => $context->intent,
                    'wilayah' => $chat->wilayah,
                    'frequency' => 0,
                ]
            );
            $cache->increment('frequency');

            $this->processRealTimeFeedback($chat);

        } catch (\Throwable $e) {
            Log::warning('[AILifecycle] tickSecond error: ' . $e->getMessage());
        }
    }

    public function tickMinute(): array
    {
        $synthStats = $this->synthesizer->synthesizeFromChatReplies(20);
        return [
            'action' => 'minute_synthesis',
            'created' => $synthStats['created'],
            'skipped' => $synthStats['skipped'],
        ];
    }

    public function tickHour(): array
    {
        $synthStats = $this->synthesizer->synthesizeFromSuccessfulAnswers(10);
        $contextStats = $this->synthesizer->synthesizeFromHighFrequencyContexts(5, 5);

        return [
            'action' => 'hourly_synthesis',
            'from_feedback' => $synthStats,
            'from_context' => $contextStats,
        ];
    }

    public function tickDay(): array
    {
        $report = $this->tuner->analyzeAndTune();

        $orphanedContexts = ContextCache::where('updated_at', '<', now()->subMonths(3))
            ->where('frequency', '<=', 1)
            ->delete();

        return [
            'action' => 'daily_tuning',
            'tuning' => $report,
            'orphaned_contexts_cleaned' => $orphanedContexts,
        ];
    }

    public function tickWeek(): array
    {
        $gaps = $this->tuner->identifyGaps();

        $fullSynth = $this->synthesizer->synthesizeFromChatReplies(100);

        return [
            'action' => 'weekly_gap_analysis',
            'gaps_found' => count($gaps),
            'gaps' => $gaps,
            'full_synthesis' => $fullSynth,
        ];
    }

    public function tickMonth(): array
    {
        $comprehensiveSynth = $this->synthesizer->synthesizeFromSuccessfulAnswers(50);
        $tuningHistory = $this->tuner->getTuningHistory();
        $growth = $this->stats->growth();

        return [
            'action' => 'monthly_comprehensive',
            'synthesis' => $comprehensiveSynth,
            'tuning_history_count' => count($tuningHistory),
            'growth' => $growth,
        ];
    }

    public function processRealTimeFeedback(Chat $chat): void
    {
        try {
            if ($chat->direction !== 'inbound') return;

            $msg = mb_strtolower(trim($chat->transcription ?? $chat->message ?? ''));
            if (mb_strlen($msg) < 3) return;

            $positiveKeywords = config('ai.skills.learning.positive_keywords', []);
            $negativePatterns = config('ai.skills.learning.negative_patterns', []);

            $isPositive = false;
            $isNegative = false;

            foreach ($positiveKeywords as $kw) {
                if (str_contains($msg, $kw)) { $isPositive = true; break; }
            }

            foreach ($negativePatterns as $pattern) {
                if (str_contains($msg, $pattern)) { $isNegative = true; break; }
            }

            if (!$isPositive && !$isNegative) return;

            $previousAnswer = Chat::where('contact_number', $chat->contact_number)
                ->where('direction', 'outbound')
                ->where('timestamp', '<', $chat->timestamp)
                ->orderByDesc('timestamp')
                ->first();

            if (!$previousAnswer) return;

            $prevQuestion = $previousAnswer->repliedTo
                ?? Chat::where('contact_number', $chat->contact_number)
                    ->where('direction', 'inbound')
                    ->where('timestamp', '<', $previousAnswer->timestamp)
                    ->orderByDesc('timestamp')
                    ->first();

            if (!$prevQuestion) return;

            \App\Models\Skills\AnswerFeedback::create([
                'chat_id' => $prevQuestion->id,
                'answer_chat_id' => $previousAnswer->id,
                'skill_used' => 'realtime_detected',
                'question' => $prevQuestion->message ?? $prevQuestion->transcription ?? '',
                'answer' => $previousAnswer->message ?? '',
                'was_helpful' => $isPositive,
                'auto_detected' => true,
                'detection_method' => $isPositive ? 'positive_keyword' : 'negative_pattern',
                'metadata' => [
                    'realtime' => true,
                    'feedback_message' => $msg,
                    'matched_keyword' => $isPositive
                        ? $this->findMatch($msg, $positiveKeywords)
                        : $this->findMatch($msg, $negativePatterns),
                ],
            ]);

        } catch (\Throwable $e) {
            Log::warning('[AILifecycle] processRealTimeFeedback error: ' . $e->getMessage());
        }
    }

    public function getVitalStats(): array
    {
        return $this->stats->getAll();
    }

    public function getTuningParams(): array
    {
        return $this->tuner->getCurrentParams();
    }

    public function getState(): array
    {
        return Cache::get(self::STATE_CACHE_KEY, [
            'created_at' => now()->toIso8601String(),
            'total_heartbeats' => 0,
        ]);
    }

    private function saveState(array $state): void
    {
        Cache::put(self::STATE_CACHE_KEY, $state, now()->addDays(30));
    }

    private function findMatch(string $text, array $keywords): ?string
    {
        foreach ($keywords as $kw) {
            if (str_contains($text, $kw)) return $kw;
        }
        return null;
    }
}
