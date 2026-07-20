<?php

namespace App\Services\Skills\Lifecycle;

use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Models\Skills\AnswerFeedback;
use App\Models\Skills\ContextCache;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AIVitalStats
{
    public function getAll(): array
    {
        return [
            'growth' => $this->growth(),
            'knowledge' => $this->knowledge(),
            'accuracy' => $this->accuracy(),
            'coverage' => $this->coverage(),
            'activity' => $this->activity(),
            'learning_curve' => $this->learningCurve(),
            'last_heartbeat' => $this->lastHeartbeat(),
        ];
    }

    public function growth(): array
    {
        return [
            'total_questions_processed' => ContextCache::sum('frequency'),
            'unique_contexts_cached' => ContextCache::count(),
            'total_feedback_received' => AnswerFeedback::count(),
            'feedback_with_rating' => AnswerFeedback::whereNotNull('was_helpful')->count(),
            'knowledge_items_total' => KnowledgeItem::count(),
            'knowledge_items_verified' => KnowledgeItem::where('verified', true)->count(),
            'knowledge_items_active' => KnowledgeItem::where('is_active', true)->count(),
        ];
    }

    public function knowledge(): array
    {
        $byCategory = KnowledgeItem::selectRaw('COALESCE(category, "lainnya") as category, COUNT(*) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category')
            ->toArray();

        $mostUsed = KnowledgeItem::orderByDesc('frequency')
            ->limit(5)
            ->get(['question', 'frequency']);

        return [
            'by_category' => $byCategory,
            'most_used' => $mostUsed->toArray(),
            'with_fulltext' => KnowledgeItem::whereNotNull('question')
                ->where('question', '!=', '')
                ->count(),
        ];
    }

    public function accuracy(): array
    {
        $helpful = AnswerFeedback::where('was_helpful', true)->count();
        $notHelpful = AnswerFeedback::where('was_helpful', false)->count();
        $total = $helpful + $notHelpful;

        $bySkill = AnswerFeedback::whereNotNull('was_helpful')
            ->selectRaw('skill_used,
                COUNT(*) as total,
                SUM(CASE WHEN was_helpful = 1 THEN 1 ELSE 0 END) as helpful,
                SUM(CASE WHEN was_helpful = 0 THEN 1 ELSE 0 END) as not_helpful')
            ->groupBy('skill_used')
            ->get()
            ->keyBy('skill_used');

        $byDay = AnswerFeedback::whereNotNull('was_helpful')
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('DATE(created_at) as date,
                COUNT(*) as total,
                SUM(CASE WHEN was_helpful = 1 THEN 1 ELSE 0 END) as helpful')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return [
            'overall_accuracy' => $total > 0 ? round(($helpful / $total) * 100, 1) : 0,
            'total_rated' => $total,
            'helpful' => $helpful,
            'not_helpful' => $notHelpful,
            'by_skill' => $bySkill,
            'by_day' => $byDay,
        ];
    }

    public function coverage(): array
    {
        $byWilayah = KnowledgeItem::selectRaw('COALESCE(wilayah, "Semua Wilayah") as wilayah, COUNT(*) as total')
            ->groupBy('wilayah')
            ->orderByDesc('total')
            ->pluck('total', 'wilayah')
            ->toArray();

        $recentQuestions = Chat::where('direction', 'inbound')
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $answeredQuestions = Chat::where('direction', 'inbound')
            ->whereNotNull('replied_to_id')
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        return [
            'by_wilayah' => $byWilayah,
            'topics_in_knowledge_base' => KnowledgeItem::distinct('category')->count(),
            'questions_last_7days' => $recentQuestions,
            'answered_last_7days' => $answeredQuestions,
            'coverage_ratio' => $recentQuestions > 0
                ? round(($answeredQuestions / $recentQuestions) * 100, 1)
                : 0,
        ];
    }

    public function activity(): array
    {
        $now = now();

        $inboundToday = Chat::where('direction', 'inbound')
            ->whereDate('created_at', $now->toDateString())
            ->count();

        $outboundToday = Chat::where('direction', 'outbound')
            ->whereDate('created_at', $now->toDateString())
            ->count();

        $contextsByHour = ContextCache::where('created_at', '>=', $now->copy()->subDay())
            ->selectRaw('HOUR(created_at) as hour, COUNT(*) as total')
            ->groupBy('hour')
            ->orderBy('hour')
            ->pluck('total', 'hour');

        $feedbackByHour = AnswerFeedback::where('created_at', '>=', $now->copy()->subDay())
            ->selectRaw('HOUR(created_at) as hour, COUNT(*) as total')
            ->groupBy('hour')
            ->orderBy('hour')
            ->pluck('total', 'hour');

        return [
            'inbound_today' => $inboundToday,
            'outbound_today' => $outboundToday,
            'contexts_cached_last_24h' => ContextCache::where('created_at', '>=', $now->copy()->subDay())->count(),
            'feedback_last_24h' => AnswerFeedback::where('created_at', '>=', $now->copy()->subDay())->count(),
            'contexts_by_hour' => $contextsByHour,
            'feedback_by_hour' => $feedbackByHour,
        ];
    }

    public function learningCurve(): array
    {
        $daily = AnswerFeedback::whereNotNull('was_helpful')
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('DATE(created_at) as date,
                COUNT(*) as total,
                SUM(CASE WHEN was_helpful = 1 THEN 1 ELSE 0 END) as helpful')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $knowledgeGrowth = KnowledgeItem::where('created_at', '>=', now()->subDays(30))
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date');

        $contextGrowth = ContextCache::where('created_at', '>=', now()->subDays(30))
            ->selectRaw('DATE(created_at) as date, SUM(frequency) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->pluck('total', 'date');

        return [
            'daily_feedback' => $daily,
            'knowledge_growth' => $knowledgeGrowth,
            'context_growth' => $contextGrowth,
        ];
    }

    public function lastHeartbeat(): array
    {
        $cache = cache()->get('ai_last_heartbeat');
        return [
            'timestamp' => $cache,
            'ago' => $cache ? Carbon::parse($cache)->diffForHumans() : 'never',
            'is_alive' => $cache && Carbon::parse($cache)->diffInMinutes() < 5,
        ];
    }

    public function recordHeartbeat(): void
    {
        cache()->put('ai_last_heartbeat', now()->toIso8601String(), 3600);
    }
}
