<?php

namespace App\Services\Skills\Lifecycle;

use App\Models\Skills\AnswerFeedback;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SelfTuningEngine
{
    private const CACHE_KEY = 'ai_tuning_params';
    private const HISTORY_KEY = 'ai_tuning_history';

    public function analyzeAndTune(): array
    {
        $report = [
            'timestamp' => now()->toIso8601String(),
            'adjustments' => [],
            'current_params' => [],
        ];

        $total = AnswerFeedback::whereNotNull('was_helpful')->count();
        if ($total < 10) {
            $report['message'] = 'Not enough data for tuning (need min 10 feedbacks)';
            return $report;
        }

        $params = $this->getCurrentParams();

        $level3Accuracy = $this->getSkillAccuracy('knowledge_base', 3);
        $level2Accuracy = $this->getSkillAccuracy('knowledge_base', 2);
        $level1Accuracy = $this->getSkillAccuracy('knowledge_base', 1);
        $historicalAccuracy = $this->getSkillAccuracy('historical');
        $chatHistoryAccuracy = $this->getSkillAccuracy('chat_history');
        $aiFallbackAccuracy = $this->getSkillAccuracy('ai_fallback');

        $adjustments = [];

        if ($level3Accuracy !== null && $level3Accuracy < 60 && $params['level3'] < 0.95) {
            $old = $params['level3'];
            $params['level3'] = min(0.95, $params['level3'] + 0.05);
            $adjustments[] = "level3_threshold: {$old} → {$params['level3']} (accuracy was {$level3Accuracy}%)";
        }

        if ($level3Accuracy !== null && $level3Accuracy > 90 && $params['level3'] > 0.75) {
            $old = $params['level3'];
            $params['level3'] = max(0.75, $params['level3'] - 0.03);
            $adjustments[] = "level3_threshold: {$old} → {$params['level3']} (accuracy was {$level3Accuracy}%)";
        }

        if ($level2Accuracy !== null && $level2Accuracy < 55 && $params['level2'] < 0.80) {
            $old = $params['level2'];
            $params['level2'] = min(0.80, $params['level2'] + 0.05);
            $adjustments[] = "level2_threshold: {$old} → {$params['level2']} (accuracy was {$level2Accuracy}%)";
        }

        if ($level2Accuracy !== null && $level2Accuracy > 85 && $params['level2'] > 0.55) {
            $old = $params['level2'];
            $params['level2'] = max(0.55, $params['level2'] - 0.03);
            $adjustments[] = "level2_threshold: {$old} → {$params['level2']} (accuracy was {$level2Accuracy}%)";
        }

        if ($level1Accuracy !== null && $level1Accuracy < 40 && $params['level1'] < 0.60) {
            $old = $params['level1'];
            $params['level1'] = min(0.60, $params['level1'] + 0.05);
            $adjustments[] = "level1_threshold: {$old} → {$params['level1']} (accuracy was {$level1Accuracy}%)";
        }

        if ($level1Accuracy !== null && $level1Accuracy > 80 && $params['level1'] > 0.30) {
            $old = $params['level1'];
            $params['level1'] = max(0.30, $params['level1'] - 0.03);
            $adjustments[] = "level1_threshold: {$old} → {$params['level1']} (accuracy was {$level1Accuracy}%)";
        }

        Cache::put(self::CACHE_KEY, $params, now()->addDays(7));
        $this->recordHistory($params, $adjustments);

        $report['adjustments'] = $adjustments;
        $report['current_params'] = $params;
        $report['accuracies'] = [
            'level3' => $level3Accuracy,
            'level2' => $level2Accuracy,
            'level1' => $level1Accuracy,
            'historical' => $historicalAccuracy,
            'chat_history' => $chatHistoryAccuracy,
            'ai_fallback' => $aiFallbackAccuracy,
        ];

        Log::info('[SelfTuningEngine] Tuning completed', $report);
        return $report;
    }

    public function getCurrentParams(): array
    {
        $defaults = [
            'level3' => config('ai.skills.matching.level3_threshold', 0.85),
            'level2' => config('ai.skills.matching.level2_threshold', 0.65),
            'level1' => config('ai.skills.matching.level1_threshold', 0.40),
        ];

        return Cache::get(self::CACHE_KEY, $defaults);
    }

    public function getTuningHistory(int $limit = 10): array
    {
        return Cache::get(self::HISTORY_KEY, []);
    }

    public function identifyGaps(): array
    {
        $gaps = [];

        $lowAccuracySkills = AnswerFeedback::whereNotNull('was_helpful')
            ->selectRaw('skill_used,
                COUNT(*) as total,
                SUM(CASE WHEN was_helpful = 1 THEN 1 ELSE 0 END) as helpful')
            ->groupBy('skill_used')
            ->having('total', '>=', 5)
            ->get()
            ->filter(fn($s) => ($s->helpful / $s->total) < 0.4);

        foreach ($lowAccuracySkills as $skill) {
            $gaps[] = [
                'type' => 'low_accuracy',
                'skill' => $skill->skill_used,
                'accuracy' => round(($skill->helpful / $skill->total) * 100, 1),
                'total_rated' => $skill->total,
            ];
        }

        $highFrequencyNoKB = \App\Models\Skills\ContextCache::where('frequency', '>=', 3)
            ->orderByDesc('frequency')
            ->limit(10)
            ->get()
            ->map(fn($c) => [
                'type' => 'missing_knowledge',
                'question' => mb_substr($c->question_sample, 0, 100),
                'frequency' => $c->frequency,
                'intent' => $c->intent,
            ]);

        foreach ($highFrequencyNoKB as $gap) {
            $gaps[] = $gap;
        }

        return $gaps;
    }

    private function getSkillAccuracy(string $skill, ?int $level = null): ?float
    {
        $query = AnswerFeedback::whereNotNull('was_helpful')
            ->where('skill_used', $skill);

        if ($level !== null) {
            $query->where('metadata->matchLevel', $level);
        }

        $total = (clone $query)->count();
        if ($total < 3) return null;

        $helpful = (clone $query)->where('was_helpful', true)->count();
        return round(($helpful / $total) * 100, 1);
    }

    private function recordHistory(array $params, array $adjustments): void
    {
        $history = Cache::get(self::HISTORY_KEY, []);
        $history[] = [
            'timestamp' => now()->toIso8601String(),
            'params' => $params,
            'adjustments' => $adjustments,
        ];

        Cache::put(self::HISTORY_KEY, array_slice($history, -50), now()->addDays(30));
    }
}
