<?php

namespace App\Jobs;

use App\Services\ChatDailyStatService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshChatDailyStatsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct(
        public string $date,
        public ?string $wilayah = null,
    ) {}

    public function handle(ChatDailyStatService $stats): void
    {
        $stats->rebuildDate($this->date, $this->wilayah);
    }
}
