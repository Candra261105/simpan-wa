<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property int $id @property string $question @property string $answer @property string|null $category @property string|null $wilayah @property array|null $source_chat_ids @property int $frequency @property bool $ai_generated @property bool $verified @property bool $is_active @property array|null $metadata @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class KnowledgeItem extends Model
{
    use HasUuids;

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
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'source_chat_ids' => 'array',
        'frequency'       => 'integer',
        'ai_generated'    => 'boolean',
        'verified'        => 'boolean',
        'is_active'       => 'boolean',
        'metadata'        => 'array',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
