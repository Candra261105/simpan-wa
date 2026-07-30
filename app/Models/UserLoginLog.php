<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $user_id @property \Carbon\Carbon|null $login_at @property \Carbon\Carbon|null $logout_at @property string|null $ip_address @property string|null $user_agent @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class UserLoginLog extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'user_id', 'login_at', 'logout_at', 'ip_address', 'user_agent',
    ];

    protected $casts = [
        'login_at'  => 'datetime',
        'logout_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
