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

        try {
            $sentiment = $ai->analyzeSentiment($chat->message ?? '');
        } catch (\Throwable $e) {
            return;
        }

        $sentiment = in_array($sentiment, ['positif', 'netral', 'negatif'], true) ? $sentiment : 'netral';
        $updates = ['sentiment' => $sentiment];

        // F5 — sentimen negatif otomatis menaikkan prioritas & meminta petugas manusia
        if ($sentiment === 'negatif') {
            $updates['priority'] = 'high';
            $updates['needs_human'] = true;
            $updates['escalated_at'] = $chat->escalated_at ?? now();
        }

        $chat->update($updates);
        DashboardCacheService::forgetWilayah($chat->wilayah);
        RefreshChatDailyStatsJob::dispatch($chat->timestamp?->toDateString() ?? now()->toDateString(), $chat->wilayah);
    }
}
