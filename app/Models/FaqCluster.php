<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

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
