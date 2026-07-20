<?php

namespace App\Services\Skills;

class ContextBag
{
    public ?int $year = null;

    public array $locations = [];

    public array $topics = [];

    public ?string $intent = null;

    public ?string $wilayah = null;

    public string $question;

    public string $normalized;

    public string $questionHash;

    public function hasYear(): bool
    {
        return $this->year !== null;
    }

    public function hasLocations(): bool
    {
        return !empty($this->locations);
    }

    public function hasTopics(): bool
    {
        return !empty($this->topics);
    }

    public function topicCount(): int
    {
        return count($this->topics);
    }
}
