<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Session WA per WILAYAH — satu nomor WA untuk satu wilayah.
 * Semua user dalam wilayah yang sama (admin, koordinator, petugas)
 * berbagi session WhatsApp yang sama.
 */
class WhatsAppSession extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_sessions';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'user_id', 'wilayah', 'region_code', 'session_key', 'connected',
        'wa_number', 'wa_name', 'qr_code', 'connected_at', 'last_heartbeat',
    ];

    protected $casts = [
        'connected'      => 'boolean',
        'connected_at'   => 'datetime',
        'last_heartbeat' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeConnected($query)
    {
        return $query->where('connected', true);
    }

    public static function forWilayah(string $wilayah): ?self
    {
        return static::where('wilayah', $wilayah)->first();
    }

    public static function connectedForWilayah(string $wilayah): ?self
    {
        return static::where('wilayah', $wilayah)->where('connected', true)->first();
    }

    public static function ensureForUser(User $user): self
    {
        return static::firstOrCreate(
            ['wilayah' => $user->wilayah],
            [
                'id'          => (string) \Illuminate\Support\Str::uuid(),
                'user_id'     => $user->id,
                'region_code' => $user->region_code,
                'session_key' => 'wa_user_' . str_replace('-', '', $user->id),
                'connected'   => false,
            ]
        );
    }
}
