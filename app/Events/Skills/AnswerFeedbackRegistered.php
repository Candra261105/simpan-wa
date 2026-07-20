<?php

namespace App\Events\Skills;

use App\Models\Chat;
use Illuminate\Foundation\Events\Dispatchable;

class AnswerFeedbackRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly Chat $question,
        public readonly Chat $answer,
        public readonly bool $wasHelpful,
        public readonly string $method,
    ) {}
}
