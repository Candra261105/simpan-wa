<?php

namespace App\Services\Skills\Skills;

use App\Models\Chat;
use App\Models\KnowledgeItem;
use App\Services\Skills\ContextBag;
use App\Services\Skills\SkillInterface;
use App\Services\Skills\SkillResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class KnowledgeBaseSkill implements SkillInterface
{
    public function name(): string
    {
        return 'knowledge_base';
    }

    public function canHandle(ContextBag $context): bool
    {
        return $context->hasTopics();
    }

    public function confidence(ContextBag $context): float
    {
        if (!$context->hasTopics()) return 0.0;

        $base = min(0.5, count($context->topics) * 0.15);
        $yearBonus = $context->hasYear() ? 0.15 : 0;
        $locationBonus = $context->hasLocations() ? 0.15 : 0;

        return min(1.0, $base + $yearBonus + $locationBonus);
    }

    public function execute(ContextBag $context): SkillResult
    {
        $items = $this->loadItems($context);
        if ($items->isEmpty()) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        $result = $this->matchLevel3($items, $context);
        if ($result->found) return $result;

        $result = $this->matchLevel2($items, $context);
        if ($result->found) return $result;

        $result = $this->matchLevel1($items, $context);
        if ($result->found) return $result;

        return new SkillResult(['found' => false, 'skillName' => $this->name()]);
    }

    public function learn(Chat $question, Chat $answer, bool $wasHelpful): void
    {
        if ($wasHelpful) {
            $item = KnowledgeItem::where('question', $question->message)
                ->orWhere('id', $question->replied_to_id)
                ->first();
            if ($item) {
                $item->increment('frequency');
            }
        }
    }

    private function loadItems(ContextBag $context): \Illuminate\Support\Collection
    {
        $query = KnowledgeItem::where(function ($q) use ($context) {
            $q->where('wilayah', $context->wilayah)
              ->orWhere('wilayah', 'Semua Wilayah')
              ->orWhereNull('wilayah');
        });

        if (Schema::hasColumn('knowledge_items', 'is_active')) {
            $query->where('is_active', true);
        }

        return $query->get(['id', 'question', 'answer', 'category', 'frequency', 'wilayah']);
    }

    private function matchLevel3(\Illuminate\Support\Collection $items, ContextBag $context): SkillResult
    {
        if (!$context->hasYear() || count($context->topics) < 2) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        $scored = [];
        $yearStr = (string) $context->year;

        foreach ($items as $item) {
            $combined = $this->normalize($item->question . ' ' . $item->answer . ' ' . ($item->category ?? ''));

            if (!str_contains($combined, $yearStr)) continue;

            $matched = 0;
            foreach ($context->topics as $kw) {
                if (str_contains($combined, $kw)) $matched++;
            }
            if ($matched < 2) continue;

            $hasLocation = $this->hasAnyLocation($combined, $context->locations);
            $sameWilayah = $context->wilayah && $item->wilayah
                && ($item->wilayah === $context->wilayah || $item->wilayah === 'Semua Wilayah');
            if (!$hasLocation && !$sameWilayah) continue;

            $score = ($matched / max(count($context->topics), 1)) * 0.4
                + 0.25 + ($hasLocation ? 0.2 : 0) + ($sameWilayah ? 0.1 : 0)
                + min(0.05, ($item->frequency ?? 1) * 0.005);

            $scored[] = ['item' => $item, 'score' => $score, 'matched' => $matched];
        }

        return $this->pickBest($scored, 3);
    }

    private function matchLevel2(\Illuminate\Support\Collection $items, ContextBag $context): SkillResult
    {
        if (count($context->topics) < 2) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        $scored = [];

        foreach ($items as $item) {
            $combined = $this->normalize($item->question . ' ' . $item->answer . ' ' . ($item->category ?? ''));

            $matched = 0;
            foreach ($context->topics as $kw) {
                if (str_contains($combined, $kw)) $matched++;
            }
            if ($matched < 2) continue;

            $hasYear = $context->hasYear() && str_contains($combined, (string) $context->year);
            $hasLocation = $this->hasAnyLocation($combined, $context->locations);
            $sameWilayah = $context->wilayah && $item->wilayah
                && ($item->wilayah === $context->wilayah || $item->wilayah === 'Semua Wilayah');
            if (!$hasYear && !$hasLocation && !$sameWilayah) continue;

            $score = ($matched / max(count($context->topics), 1)) * 0.4
                + ($hasYear ? 0.25 : 0) + ($hasLocation ? 0.2 : 0) + ($sameWilayah ? 0.1 : 0)
                + min(0.05, ($item->frequency ?? 1) * 0.005);

            $scored[] = ['item' => $item, 'score' => $score, 'matched' => $matched];
        }

        return $this->pickBest($scored, 2);
    }

    private function matchLevel1(\Illuminate\Support\Collection $items, ContextBag $context): SkillResult
    {
        $scored = [];

        foreach ($items as $item) {
            $combined = $this->normalize($item->question . ' ' . $item->answer . ' ' . ($item->category ?? ''));

            $matched = 0;
            foreach ($context->topics as $kw) {
                if (str_contains($combined, $kw)) $matched++;
            }
            if ($matched < 1) continue;

            $sameWilayah = $context->wilayah && $item->wilayah
                && ($item->wilayah === $context->wilayah || $item->wilayah === 'Semua Wilayah');

            $score = (1.0 / max(count($context->topics), 1)) * 0.4
                + ($sameWilayah ? 0.2 : 0)
                + min(0.1, ($item->frequency ?? 1) * 0.01);

            $scored[] = ['item' => $item, 'score' => $score, 'matched' => $matched];
        }

        return $this->pickBest($scored, 1);
    }

    private function pickBest(array $scored, int $level): SkillResult
    {
        if (empty($scored)) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        $best = $scored[0];

        $threshold = config("ai.skills.matching.level{$level}_threshold",
            match ($level) { 3 => 0.85, 2 => 0.65, default => 0.40 }
        );

        if ($best['score'] < $threshold) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        return new SkillResult([
            'found' => true,
            'answer' => $best['item']->answer,
            'confidence' => min(1.0, $best['score']),
            'matchLevel' => $level,
            'skillName' => $this->name(),
            'source' => 'knowledge_base',
            'matchedQuestion' => $best['item']->question,
            'metadata' => [
                'knowledge_item_id' => $best['item']->id,
                'matched_topics' => $best['matched'],
                'total_topics' => 0,
                'score' => round($best['score'], 4),
            ],
        ]);
    }

    private function hasAnyLocation(string $text, array $locations): bool
    {
        foreach ($locations as $loc) {
            if (str_contains($text, $loc)) return true;
        }
        return false;
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }
}
