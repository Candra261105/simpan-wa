<?php

namespace App\Services\Skills\Skills;

use App\Models\Chat;
use App\Services\Skills\ContextBag;
use App\Services\Skills\SkillInterface;
use App\Services\Skills\SkillResult;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ChatHistorySkill implements SkillInterface
{
    public function name(): string
    {
        return 'chat_history';
    }

    public function canHandle(ContextBag $context): bool
    {
        return $context->hasTopics();
    }

    public function confidence(ContextBag $context): float
    {
        return min(0.5, count($context->topics) * 0.12);
    }

    public function execute(ContextBag $context): SkillResult
    {
        try {
            $pairs = $this->loadChatPairs($context);
            if ($pairs->isEmpty()) {
                return new SkillResult(['found' => false, 'skillName' => $this->name()]);
            }

            $normQuestion = $this->normalize($context->question);
            $bestMatch = null;
            $bestScore = 0.0;

            foreach ($pairs as $pair) {
                $score = $this->similarityScore($normQuestion, $this->normalize($pair->question));

                $contextBonus = $this->contextBonus($pair->question, $context);
                $score = min(1.0, $score + $contextBonus);

                if ($score > $bestScore && $score >= 0.40) {
                    $bestScore = $score;
                    $bestMatch = $pair;
                }
            }

            if (! $bestMatch) {
                return new SkillResult(['found' => false, 'skillName' => $this->name()]);
            }

            return new SkillResult([
                'found' => true,
                'answer' => $bestMatch->answer,
                'confidence' => min(1.0, $bestScore),
                'matchLevel' => 2,
                'skillName' => $this->name(),
                'source' => 'chat_history',
                'matchedQuestion' => $bestMatch->question,
                'metadata' => ['score' => round($bestScore, 4)],
            ]);

        } catch (\Throwable $e) {
            Log::warning('[ChatHistorySkill] Error: '.$e->getMessage());

            return new SkillResult(['found' => false, 'skillName' => $this->name()]);
        }
    }

    public function learn(Chat $question, Chat $answer, bool $wasHelpful): void {}

    private function loadChatPairs(ContextBag $context): Collection
    {
        $wilayah = $context->wilayah;

        // Ambil chat lalu dekripsi lewat cast Eloquent (kolom message terenkripsi).
        $chats = Chat::query()
            ->whereIn('direction', ['inbound', 'outbound'])
            ->when($wilayah, fn ($q) => $q->where('wilayah', $wilayah))
            ->select(['id', 'contact_number', 'direction', 'message', 'timestamp', 'replied_to_id'])
            ->orderByDesc('timestamp')
            ->limit(1000)
            ->get();

        $outboundById = $chats->where('direction', 'outbound')->keyBy('id');
        $pairs = [];

        foreach ($chats as $chat) {
            if ($chat->direction !== 'inbound' || ! $chat->replied_to_id) {
                continue;
            }
            $answer = $outboundById->get($chat->replied_to_id);
            if (! $answer || mb_strlen((string) $answer->message) < 20) {
                continue;
            }
            $pairs[] = (object) [
                'question' => $chat->message,
                'answer' => $answer->message,
                'timestamp' => $chat->timestamp,
            ];
        }

        return collect(array_slice($pairs, 0, 500));
    }

    private function contextBonus(string $question, ContextBag $context): float
    {
        $bonus = 0.0;
        $normQ = $this->normalize($question);

        if ($context->hasYear() && str_contains($normQ, (string) $context->year)) {
            $bonus += 0.15;
        }

        foreach ($context->locations as $loc) {
            if (str_contains($normQ, $loc)) {
                $bonus += 0.1;
                break;
            }
        }

        return $bonus;
    }

    private function similarityScore(string $a, string $b): float
    {
        if ($a === '' || $b === '') {
            return 0.0;
        }
        if ($a === $b) {
            return 1.0;
        }

        similar_text($a, $b, $percent);
        $score1 = $percent / 100;

        $wordsA = array_filter(explode(' ', $a), fn ($w) => mb_strlen($w) >= 3);
        $wordsB = array_filter(explode(' ', $b), fn ($w) => mb_strlen($w) >= 3);

        $score2 = 0.0;
        if (count($wordsA) > 0 && count($wordsB) > 0) {
            $exactOverlap = count(array_intersect($wordsA, $wordsB));
            $phoneticOverlap = 0;
            $remainingA = array_diff($wordsA, $wordsB);
            $remainingB = array_diff($wordsB, $wordsA);
            foreach ($remainingA as $wa) {
                foreach ($remainingB as $wb) {
                    if (levenshtein($wa, $wb) <= 2) {
                        $phoneticOverlap++;
                        break;
                    }
                }
            }
            $totalOverlap = $exactOverlap + $phoneticOverlap;
            $score2 = $totalOverlap / max(count($wordsA), 1);
        }

        $finalScore = max($score1 * 0.4 + $score2 * 0.6, $score2);

        return min(1.0, $finalScore);
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }
}
