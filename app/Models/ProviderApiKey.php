<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ProviderApiKey extends Model
{
    use HasFactory, HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'ai_provider_id',
        'user_id',
        'wilayah',
        'provider',
        'display_name',
        'label',
        'api_key_encrypted',
        'encrypted_key',
        'preferred_model',
        'monthly_token_limit',
        'tokens_used',
        'priority',
        'is_active',
        'status',
        'status_message',
        'last_checked_at',
        'response_time_ms',
    ];

    public function scopeForWilayah($query, ?string $wilayah): void
    {
        if ($wilayah) {
            $query->where('wilayah', $wilayah);
        }
    }

    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }

    public function scopeViable($query): void
    {
        $query->where('is_active', true)
            ->whereIn('status', ['valid', 'rate_limited']);
    }

    protected $hidden = [
        'api_key_encrypted',
        'encrypted_key',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'monthly_token_limit' => 'integer',
        'tokens_used' => 'integer',
        'last_checked_at' => 'datetime',
        'response_time_ms' => 'integer',
    ];

    protected $appends = [
        'ai_provider_slug',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(\Illuminate\Database\Eloquent\Model::class, 'ai_provider_id');
    }

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class, 'provider_api_key_id');
    }

    public function getAiProviderSlugAttribute(): ?string
    {
        if (! $this->ai_provider_id) {
            return null;
        }

        $provider = DB::table('ai_providers')->where('id', $this->ai_provider_id)->first();

        return $provider?->slug;
    }
}
