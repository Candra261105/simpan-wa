<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** @property int $id @property string $user_id @property string $question_cluster @property int $frequency @property array|null $sample_questions @property \Carbon\Carbon|null $last_updated @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class FaqCluster extends Model
{
    use HasUuids;

    protected $keyType  = 'string';
    public    $incrementing = false;

    protected $fillable = [
        'id', 'user_id', 'question_cluster',
        'frequency', 'sample_questions', 'last_updated',
    ];

    protected $casts = [
        'sample_questions' => 'array',
        'last_updated'     => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
