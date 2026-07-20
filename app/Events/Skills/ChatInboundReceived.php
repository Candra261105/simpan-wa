<?php

namespace App\Events\Skills;

use App\Models\Chat;
use Illuminate\Foundation\Events\Dispatchable;

class ChatInboundReceived
{
    use Dispatchable;

    public function __construct(
        public readonly Chat $chat,
    ) {}
}
