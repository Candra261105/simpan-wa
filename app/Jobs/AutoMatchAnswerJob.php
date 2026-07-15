<?php

namespace App\Jobs;

use App\Models\Chat;
use App\Services\QuestionAnswerMatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AutoMatchAnswerJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public string $answerId) {}

    public function handle(QuestionAnswerMatcher $matcher): void
    {
        $answer = Chat::find($this->answerId);
        if ($answer) {
            $matcher->autoMatchAnswer($answer);
        }
    }
}
