<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $session_id @property string|null $session_uuid @property string $user_id @property string $role @property string $message @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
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
