<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiOperation extends Model
{
    use HasUuids;

    protected $table = 'ai_operations';

    protected $fillable = [
        'user_id',
        'type',
        'status',
        'progress',
        'input_data',
        'output_data',
        'error_message',
        'provider_used',
        'model_used',
        'source',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'input_data'    => 'json',
            'output_data'   => 'json',
            'progress'      => 'integer',
            'started_at'    => 'datetime',
            'completed_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePending($q)
    {
        return $q->where('status', 'pending');
    }

    public function scopeRunning($q)
    {
        return $q->where('status', 'running');
    }

    public function scopeForUser($q, $userId)
    {
        return $q->where('user_id', $userId);
    }

    public function scopeOfType($q, string $type)
    {
        return $q->where('type', $type);
    }

    public function scopeLatest($q)
    {
        return $q->orderByDesc('created_at');
    }
}
