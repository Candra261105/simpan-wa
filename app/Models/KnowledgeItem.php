<?php

namespace App\Models;

use App\Support\FaqConfidence;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property int $id @property string $question @property string $answer @property string|null $category @property string|null $wilayah @property array|null $source_chat_ids @property int $frequency @property bool $ai_generated @property bool $verified @property bool $is_active @property array|null $metadata @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class KnowledgeItem extends Model
{
    use HasUuids, SoftDeletes;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'question',
        'answer',
        'category',
        'wilayah',
        'source_chat_ids',
        'frequency',
        'ai_generated',
        'verified',
        'confidence',
        'status',
        'version',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'source_chat_ids' => 'array',
        'frequency' => 'integer',
        'ai_generated' => 'boolean',
        'verified' => 'boolean',
        'confidence' => 'float',
        'version' => 'integer',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeReviewed($query)
    {
        return $query->where('is_active', true)->where('status', 'published')
            ->where('verified', true)
            ->where('confidence', '>=', FaqConfidence::threshold());
    }
}
