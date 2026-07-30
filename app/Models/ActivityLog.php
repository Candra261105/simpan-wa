<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $user_id @property string $action @property string|null $detail @property string|null $ip_address @property string|null $user_agent @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class ActivityLog extends Model
{
    protected $fillable = [
        'user_id', 'action', 'detail', 'ip_address', 'user_agent',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
