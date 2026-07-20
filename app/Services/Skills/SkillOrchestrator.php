<?php

namespace App\Services\Skills;

use App\Services\Skills\Skills\AiFallbackSkill;
use App\Services\Skills\Skills\ChatHistorySkill;
use App\Services\Skills\Skills\HistoricalSkill;
use App\Services\Skills\Skills\KnowledgeBaseSkill;
use Illuminate\Support\Facades\Log;

class SkillOrchestrator
{
    private array $skills = [];

    private ?SkillResult $lastResult = null;

    public function __construct(
        private readonly ContextExtractor $extractor,
        private readonly KnowledgeBaseSkill $knowledgeBase,
        private readonly HistoricalSkill $historical,
        private readonly ChatHistorySkill $chatHistory,
        private readonly AiFallbackSkill $aiFallback,
    ) {
        $this->registerDefaultSkills();
    }

    private function registerDefaultSkills(): void
    {
        $this->skills = [
            $this->knowledgeBase,
            $this->historical,
            $this->chatHistory,
            $this->aiFallback,
        ];
    }

    public function addSkill(SkillInterface $skill): void
    {
        $this->skills[] = $skill;
    }

    public function process(string $question, ?string $wilayah = null): SkillResult
    {
        $context = $this->extractor->extract($question, $wilayah);

        Log::info('[SkillOrchestrator] Processing', [
            'question' => $question,
            'year' => $context->year,
            'locations' => $context->locations,
            'topics' => $context->topics,
            'intent' => $context->intent,
            'wilayah' => $wilayah,
        ]);

        $candidates = [];
        foreach ($this->skills as $skill) {
            try {
                if ($skill->canHandle($context)) {
                    $confidence = $skill->confidence($context);
                    $candidates[] = [
                        'skill' => $skill,
                        'confidence' => $confidence,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("[SkillOrchestrator] canHandle error for {$skill->name()}: " . $e->getMessage());
            }
        }

        usort($candidates, fn($a, $b) => $b['confidence'] <=> $a['confidence']);

        foreach ($candidates as $candidate) {
            try {
                $result = $candidate['skill']->execute($context);
                if ($result->found && $result->confidence >= $this->thresholdFor($result->matchLevel)) {
                    $this->lastResult = $result;
                    Log::info('[SkillOrchestrator] Matched', [
                        'skill' => $result->skillName,
                        'matchLevel' => $result->matchLevel,
                        'confidence' => round($result->confidence, 4),
                        'source' => $result->source,
                    ]);
                    return $result;
                }
            } catch (\Throwable $e) {
                Log::warning("[SkillOrchestrator] execute error for {$candidate['skill']->name()}: " . $e->getMessage());
            }
        }

        $this->lastResult = new SkillResult([
            'found' => false,
            'answer' => null,
            'skillName' => 'none',
            'confidence' => 0.0,
        ]);

        Log::warning('[SkillOrchestrator] No skill matched', ['question' => $question]);
        return $this->lastResult;
    }

    public function getLastResult(): ?SkillResult
    {
        return $this->lastResult;
    }

    private function thresholdFor(int $level): float
    {
        return match ($level) {
            3 => config('ai.skills.matching.level3_threshold', 0.85),
            2 => config('ai.skills.matching.level2_threshold', 0.65),
            1 => config('ai.skills.matching.level1_threshold', 0.40),
            default => 0.0,
        };
    }
}
