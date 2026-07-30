<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property string $id @property string $user_id @property string $type @property string $status @property int|null $progress @property array|null $input_data @property array|null $output_data @property string|null $error_message @property string|null $provider_used @property string|null $model_used @property string|null $source @property \Carbon\Carbon|null $started_at @property \Carbon\Carbon|null $completed_at @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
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
