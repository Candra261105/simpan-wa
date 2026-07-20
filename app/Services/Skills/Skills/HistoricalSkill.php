<?php

namespace App\Services\Skills\Skills;

use App\Models\Chat;
use App\Models\RepeatedQuestionStat;
use App\Services\Skills\ContextBag;
use App\Services\Skills\SkillInterface;
use App\Services\Skills\SkillResult;
use App\Support\ChatCategory;
use Illuminate\Support\Facades\Log;

class HistoricalSkill implements SkillInterface
{
    private const MIN_FREQUENCY = 2;

    public function name(): string
    {
        return 'historical';
    }

    public function canHandle(ContextBag $context): bool
    {
        return $context->hasTopics();
    }

    public function confidence(ContextBag $context): float
    {
        return min(0.7, count($context->topics) * 0.2);
    }

    public function execute(ContextBag $context): SkillResult
    {
        $stats = RepeatedQuestionStat::where('answer_sample', '!=', '')
            ->where(function ($q) {
                $q->where('hit_count', '>=', self::MIN_FREQUENCY)
                  ->orWhere('contact_count', '>=', self::MIN_FREQUENCY);
            })
            ->orderByDesc('hit_count')
            ->limit(150)
            ->get(['question_sample', 'answer_sample', 'hit_count', 'context_key', 'contact_count']);

        if ($stats->isEmpty()) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        $scored = [];
        $normQuestion = $this->normalize($context->question);
        $qCategory = ChatCategory::detect($context->question);

        foreach ($stats as $stat) {
            $sample = trim((string) $stat->question_sample);
            $answer = trim((string) $stat->answer_sample);
            if ($sample === '' || $answer === '') continue;

            $score = $this->similarityScore($normQuestion, $this->normalize($sample));

            $statCategory = ChatCategory::detect($sample);
            if ($statCategory === $qCategory && $qCategory !== 'Lainnya') {
                $score = min(1.0, $score + 0.15);
            }

            $contextMatch = $this->contextMatchBonus($stat->question_sample, $context);
            if ($contextMatch > 0) {
                $score = min(1.0, $score + $contextMatch);
            }

            $score += min(0.08, ($stat->hit_count ?? 0) * 0.01);
            $score += min(0.06, ($stat->contact_count ?? 0) * 0.02);

            if ($score > 0.3) {
                $scored[] = [
                    'answer' => $answer,
                    'score' => $score,
                    'source' => $stat->question_sample,
                ];
            }
        }

        if (empty($scored)) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        $best = $scored[0];

        if ($best['score'] < 0.38) {
            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }

        return new SkillResult([
            'found' => true,
            'answer' => $best['answer'],
            'confidence' => min(1.0, $best['score']),
            'matchLevel' => 2,
            'skillName' => $this->name(),
            'source' => 'historical',
            'matchedQuestion' => $best['source'],
            'metadata' => ['score' => round($best['score'], 4)],
        ]);
    }

    public function learn(Chat $question, Chat $answer, bool $wasHelpful): void
    {
    }

    private function contextMatchBonus(string $sample, ContextBag $context): float
    {
        $bonus = 0.0;
        $normSample = $this->normalize($sample);

        if ($context->hasYear() && str_contains($normSample, (string) $context->year)) {
            $bonus += 0.2;
        }

        foreach ($context->locations as $loc) {
            if (str_contains($normSample, $loc)) {
                $bonus += 0.15;
                break;
            }
        }

        foreach ($context->topics as $topic) {
            if (str_contains($normSample, $topic)) {
                $bonus += 0.05;
            }
        }

        return $bonus;
    }

    private function similarityScore(string $normA, string $normB): float
    {
        if ($normA === '' || $normB === '') return 0.0;
        if ($normA === $normB) return 1.0;

        similar_text($normA, $normB, $pct);
        $score = $pct / 100;

        $wordsA = array_values(array_filter(explode(' ', $normA), fn($w) => mb_strlen($w) >= 3));
        $wordsB = array_values(array_filter(explode(' ', $normB), fn($w) => mb_strlen($w) >= 3));

        if ($wordsA !== []) {
            $overlap = count(array_intersect($wordsA, $wordsB)) / count($wordsA);
            $score = max($score, $overlap * 0.9);
        }

        return min(1.0, $score);
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }
}
