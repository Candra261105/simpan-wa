<?php

namespace App\Models;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan internal petugas pada percakapan (tidak dikirim ke pelanggan).
 *
 * @property string $id
 * @property string|null $chat_id
 * @property string|null $wilayah
 * @property string|null $contact_number
 * @property string $user_id
 * @property string $body
 */
class ChatNote extends Model
{
    use HasUuids;

    protected $table = 'chat_notes';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'chat_id', 'wilayah', 'contact_number', 'user_id', 'body',
    ];

    protected $casts = [
        'contact_number' => DeterministicEncrypted::class,
        'body' => EncryptedPii::class,
    ];

    public function scopeForContact($query, string $wilayah, string $contactNumber)
    {
        return $query->where('wilayah', $wilayah)
            ->where('contact_number', DeterministicEncrypted::encryptValue($contactNumber));
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function chat()
    {
        return $this->belongsTo(Chat::class, 'chat_id');
    }
}
