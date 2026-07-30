<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $chat_id @property string $tag_type @property string $tag_value @property float|null $confidence @property bool $ai_generated @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class MessageTag extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'chat_id',
        'tag_type',
        'tag_value',
        'confidence',
        'ai_generated',
    ];

    protected $casts = [
        'confidence'   => 'float',
        'ai_generated' => 'boolean',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }
}
