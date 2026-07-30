<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $id @property string $provider_api_key_id @property string $provider @property string $model_id @property string $name @property int $context_length @property array|null $metadata @property bool $is_active @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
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
