<?php

namespace App\Jobs;

use App\Models\Chat;
use App\Services\AI\AIProviderManager;
use App\Services\DashboardCacheService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeChatSentimentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 90;

    public function __construct(public string $chatId) {}

    public function handle(AIProviderManager $ai): void
    {
        $chat = Chat::find($this->chatId);
        if (! $chat || $chat->direction !== 'inbound' || $chat->message_type !== 'text') {
            return;
        }

        $chat->update(['sentiment' => $ai->analyzeSentiment($chat->message ?? '')]);
        DashboardCacheService::forgetWilayah($chat->wilayah);
        RefreshChatDailyStatsJob::dispatch($chat->timestamp?->toDateString() ?? now()->toDateString(), $chat->wilayah);
    }
}
