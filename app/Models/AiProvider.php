<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiProvider extends Model
{
    protected $table = 'ai_providers';

    protected $fillable = [
        'name', 'slug', 'type', 'base_url', 'is_active', 'meta',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'meta' => 'array',
    ];

    public function providerApiKeys()
    {
        return $this->hasMany(ProviderApiKey::class, 'ai_provider_id');
    }
}
