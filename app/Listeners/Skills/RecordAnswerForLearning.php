<?php

namespace App\Listeners\Skills;

use App\Events\Skills\AnswerProvided;
use App\Services\Skills\Skills\LearningSkill;
use Illuminate\Support\Facades\Log;

class RecordAnswerForLearning
{
    public function __construct(
        private readonly LearningSkill $learning,
    ) {}

    public function handle(AnswerProvided $event): void
    {
        try {
            $this->learning->processAnswer($event->question, $event->answer);
        } catch (\Throwable $e) {
            Log::warning('[RecordAnswerForLearning] Error: ' . $e->getMessage());
        }
    }
}
