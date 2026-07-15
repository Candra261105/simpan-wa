<?php

namespace App\Jobs;

use App\Models\Chat;
use App\Services\KnowledgeBaseService;
use App\Services\MessageEnrichmentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class EnrichChatMessageJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(
        private readonly string $chatId,
    ) {}

    public function handle(
        MessageEnrichmentService $enricher,
        KnowledgeBaseService $kb,
    ): void {
        try {
            $chat = Chat::find($this->chatId);
            if (!$chat || $chat->direction !== 'inbound') {
                return;
            }

            $enricher->enrich($chat);

            $reply = Chat::where('replied_to_id', $chat->id)
                ->where('direction', 'outbound')
                ->first();

            if ($reply) {
                $kb->buildFromChat($chat, $reply);
            }
        } catch (\Throwable $e) {
            Log::warning('EnrichChatMessageJob failed', [
                'chat_id' => $this->chatId,
                'error'   => $e->getMessage(),
            ]);
        }
    }
}
