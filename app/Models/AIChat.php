<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIChat extends Model
{
    protected $table = 'ai_chats';

    protected $fillable = [
        'session_id',
        'session_uuid',
        'user_id',
        'role',
        'message',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(AIChatSession::class, 'session_uuid', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
