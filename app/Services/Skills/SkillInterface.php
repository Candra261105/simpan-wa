<?php

namespace App\Services\Skills;

use App\Models\Chat;

interface SkillInterface
{
    public function canHandle(ContextBag $context): bool;

    public function execute(ContextBag $context): SkillResult;

    public function confidence(ContextBag $context): float;

    public function learn(Chat $question, Chat $answer, bool $wasHelpful): void;

    public function name(): string;
}
