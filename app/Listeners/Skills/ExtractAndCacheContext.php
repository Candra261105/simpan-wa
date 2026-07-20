<?php

namespace App\Listeners\Skills;

use App\Events\Skills\ChatInboundReceived;
use App\Services\Skills\Skills\LearningSkill;
use Illuminate\Support\Facades\Log;

class ExtractAndCacheContext
{
    public function __construct(
        private readonly LearningSkill $learning,
    ) {}

    public function handle(ChatInboundReceived $event): void
    {
        try {
            $this->learning->processInbound($event->chat);
        } catch (\Throwable $e) {
            Log::warning('[ExtractAndCacheContext] Error: ' . $e->getMessage());
        }
    }
}
