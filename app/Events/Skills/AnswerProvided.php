<?php

namespace App\Events\Skills;

use App\Models\Chat;
use Illuminate\Foundation\Events\Dispatchable;

class AnswerProvided
{
    use Dispatchable;

    public function __construct(
        public readonly Chat $question,
        public readonly Chat $answer,
    ) {}
}
