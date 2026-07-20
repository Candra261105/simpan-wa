<?php

namespace App\Models\Skills;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** @property int $id @property string $chat_id @property string|null $answer_chat_id @property int|null $knowledge_item_id @property string $skill_used @property string $question @property string $answer @property bool $was_helpful @property bool $auto_detected @property string|null $detection_method @property array|null $notes @property array|null $metadata @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class AnswerFeedback extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $table = 'answer_feedback';

    protected $fillable = [
        'chat_id',
        'answer_chat_id',
        'knowledge_item_id',
        'skill_used',
        'question',
        'answer',
        'was_helpful',
        'auto_detected',
        'detection_method',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'was_helpful'   => 'boolean',
        'auto_detected' => 'boolean',
        'metadata'      => 'array',
    ];
}
