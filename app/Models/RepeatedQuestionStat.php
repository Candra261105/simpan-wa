<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $user_id @property string $question_key @property string $answer_key @property string|null $context_key @property string $question_sample @property string $answer_sample @property int $hit_count @property int $contact_count @property array|null $contact_numbers @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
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
