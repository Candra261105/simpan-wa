<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
        'metadata',
    ];

    protected $casts = [
        'source_chat_ids' => 'array',
        'frequency'       => 'integer',
        'ai_generated'    => 'boolean',
        'verified'        => 'boolean',
        'metadata'        => 'array',
    ];
}
