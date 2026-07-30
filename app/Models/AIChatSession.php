<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string $id @property string $user_id @property string $title @property bool $is_pinned @property \Carbon\Carbon|null $last_message_at @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class AIChatSession extends Model
{
    use HasUuids;

    protected $table = 'ai_chat_sessions';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'user_id', 'title', 'is_pinned', 'last_message_at',
    ];

    protected $casts = [
        'is_pinned'        => 'boolean',
        'last_message_at'  => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AIChat::class, 'session_uuid', 'id')
            ->orderBy('id');
    }
}
