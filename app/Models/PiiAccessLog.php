<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Jejak audit setiap akses terhadap data pribadi (PII) pelanggan WhatsApp.
 *
 * @property int $id
 * @property string|null $user_id
 * @property string|null $chat_id
 * @property string|null $contact_number_masked
 * @property string $action
 * @property array|null $context
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 */
class PiiAccessLog extends Model
{
    protected $table = 'pii_access_logs';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'chat_id', 'contact_number_masked', 'action',
        'context', 'ip_address', 'user_agent', 'created_at',
    ];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];
}
