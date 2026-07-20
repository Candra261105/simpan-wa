<?php

namespace App\Services\Skills;

class SkillResult
{
    public bool $found;

    public ?string $answer = null;

    public float $confidence = 0.0;

    public string $skillName;

    public int $matchLevel = 0;

    public ?string $source = null;

    public ?string $matchedQuestion = null;

    public array $metadata = [];

    public function __construct(array $data = [])
    {
        $this->found = $data['found'] ?? false;
        $this->answer = $data['answer'] ?? null;
        $this->confidence = $data['confidence'] ?? 0.0;
        $this->skillName = $data['skillName'] ?? 'unknown';
        $this->matchLevel = $data['matchLevel'] ?? 0;
        $this->source = $data['source'] ?? null;
        $this->matchedQuestion = $data['matchedQuestion'] ?? null;
        $this->metadata = $data['metadata'] ?? [];
    }
}
