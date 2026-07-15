<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepeatedQuestionStat extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'question_key',
        'answer_key',
        'context_key',
        'question_sample',
        'answer_sample',
        'hit_count',
        'contact_count',
        'contact_numbers',
    ];

    protected $casts = [
        'hit_count'      => 'integer',
        'contact_count'  => 'integer',
        'contact_numbers' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
