<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModel extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'provider_api_key_id',
        'provider',
        'model_id',
        'name',
        'context_length',
        'metadata',
        'is_active',
    ];

    protected $casts = [
        'metadata' => 'array',
        'is_active' => 'boolean',
    ];

    public function providerKey(): BelongsTo
    {
        return $this->belongsTo(ProviderApiKey::class, 'provider_api_key_id');
    }
}
