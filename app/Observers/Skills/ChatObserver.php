<?php

namespace App\Observers\Skills;

use App\Events\Skills\AnswerProvided;
use App\Events\Skills\ChatInboundReceived;
use App\Models\Chat;
use App\Services\Skills\Lifecycle\AILifecycleManager;

class ChatObserver
{
    public function __construct(
        private readonly AILifecycleManager $lifecycle,
    ) {}

    public function created(Chat $chat): void
    {
        if ($chat->direction === 'inbound') {
            ChatInboundReceived::dispatch($chat);

            try {
                $this->lifecycle->tickSecond($chat);
            } catch (\Throwable $e) {
                report($e);
            }
            return;
        }

        if ($chat->direction === 'outbound' && $chat->replied_to_id) {
            $question = Chat::find($chat->replied_to_id);
            if ($question) {
                AnswerProvided::dispatch($question, $chat);
            }
        }
    }
}
