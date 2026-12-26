<?php

namespace App\Models;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Ringkasan otomatis satu percakapan (wilayah + kontak).
 *
 * @property string $id
 * @property string $wilayah
 * @property string $contact_number
 * @property string|null $contact_name
 * @property string $summary
 * @property string|null $sentiment
 * @property string $priority
 * @property int $message_count
 * @property Carbon|null $generated_at
 */
class ConversationSummary extends Model
{
    use HasUuids;

    protected $table = 'conversation_summaries';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'wilayah', 'contact_number', 'contact_name', 'summary',
        'sentiment', 'priority', 'message_count', 'generated_at',
    ];

    public function scopeForContact($query, string $wilayah, string $contactNumber)
    {
        return $query->where('wilayah', $wilayah)
            ->where('contact_number', DeterministicEncrypted::encryptValue($contactNumber));
    }

    protected $casts = [
        'contact_number' => DeterministicEncrypted::class,
        'contact_name' => EncryptedPii::class,
        'summary' => EncryptedPii::class,
        'message_count' => 'integer',
        'generated_at' => 'datetime',
    ];
}
