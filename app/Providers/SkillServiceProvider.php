<?php

namespace App\Providers;

use App\Models\Chat;
use App\Observers\Skills\ChatObserver;
use App\Services\AI\AIProviderManager;
use App\Services\RepeatedQuestionRecorder;
use App\Services\Skills\ContextExtractor;
use App\Services\Skills\Lifecycle\AILifecycleManager;
use App\Services\Skills\Lifecycle\AIVitalStats;
use App\Services\Skills\Lifecycle\KnowledgeSynthesizer;
use App\Services\Skills\Lifecycle\SelfTuningEngine;
use App\Services\Skills\SkillOrchestrator;
use App\Services\Skills\Skills\AiFallbackSkill;
use App\Services\Skills\Skills\ChatHistorySkill;
use App\Services\Skills\Skills\HistoricalSkill;
use App\Services\Skills\Skills\KnowledgeBaseSkill;
use App\Services\Skills\Skills\LearningSkill;
use Illuminate\Support\ServiceProvider;

class SkillServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (!config('ai.skills.enabled', false)) {
            return;
        }

        // ── Core Skills ──────────────────────────────────────────
        $this->app->singleton(ContextExtractor::class);

        $this->app->singleton(LearningSkill::class, function ($app) {
            return new LearningSkill(
                $app->make(ContextExtractor::class),
                $app->make(RepeatedQuestionRecorder::class),
            );
        });

        $this->app->singleton(KnowledgeBaseSkill::class);
        $this->app->singleton(HistoricalSkill::class);
        $this->app->singleton(ChatHistorySkill::class);

        $this->app->singleton(AiFallbackSkill::class, function ($app) {
            return new AiFallbackSkill($app->make(AIProviderManager::class));
        });

        $this->app->singleton(SkillOrchestrator::class, function ($app) {
            return new SkillOrchestrator(
                $app->make(ContextExtractor::class),
                $app->make(KnowledgeBaseSkill::class),
                $app->make(HistoricalSkill::class),
                $app->make(ChatHistorySkill::class),
                $app->make(AiFallbackSkill::class),
            );
        });

        // ── Lifecycle System ─────────────────────────────────────
        $this->app->singleton(AIVitalStats::class);

        $this->app->singleton(KnowledgeSynthesizer::class, function ($app) {
            return new KnowledgeSynthesizer(
                $app->make(ContextExtractor::class),
            );
        });

        $this->app->singleton(SelfTuningEngine::class);

        $this->app->singleton(AILifecycleManager::class, function ($app) {
            return new AILifecycleManager(
                $app->make(AIVitalStats::class),
                $app->make(KnowledgeSynthesizer::class),
                $app->make(SelfTuningEngine::class),
                $app->make(SkillOrchestrator::class),
            );
        });
    }

    public function boot(): void
    {
        if (!config('ai.skills.enabled', false)) {
            return;
        }

        Chat::observe(ChatObserver::class);
    }
}
