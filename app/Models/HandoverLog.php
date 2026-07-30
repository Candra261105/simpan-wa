<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** @property int $id @property string $chat_id @property string|null $user_id @property string $contact_number @property string $reason @property string|null $handled_by @property bool $notified @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class HandoverLog extends Model
{
    use HasUuids;

    protected $keyType  = 'string';
    public    $incrementing = false;

    protected $fillable = [
        'id', 'chat_id', 'user_id', 'contact_number',
        'reason', 'handled_by', 'notified',
    ];

    protected $casts = ['notified' => 'boolean'];

    public function chat()
    {
        return $this->belongsTo(Chat::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
