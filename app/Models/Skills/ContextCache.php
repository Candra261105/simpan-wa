<?php

namespace App\Models\Skills;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property int $id @property string $question_hash @property string $question_sample @property string|null $year @property string|null $location @property array|null $topics @property string|null $intent @property string|null $wilayah @property array|null $matched_answer_ids @property array|null $metadata @property int $frequency @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class ContextCache extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $table = 'context_caches';

    protected $fillable = [
        'question_hash',
        'question_sample',
        'year',
        'location',
        'topics',
        'intent',
        'wilayah',
        'matched_answer_ids',
        'metadata',
        'frequency',
    ];

    protected $casts = [
        'year'               => 'integer',
        'topics'             => 'array',
        'matched_answer_ids' => 'array',
        'metadata'           => 'array',
        'frequency'          => 'integer',
    ];
}
