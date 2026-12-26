<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatTemplate extends Model
{
    use SoftDeletes;

    protected $table = 'chat_templates';

    protected $fillable = [
        'title',
        'wilayah',
        'content',
        'type',
        'buttons',
        'category',
        'keywords',
        'variables',
        'source',
        'source_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'keywords' => 'array',
        'variables' => 'array',
        'buttons' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function usages()
    {
        return $this->hasMany(TemplateUsage::class, 'template_id');
    }

    public function scopeVisibleTo($query)
    {
        $user = auth()->user();
        if ($user?->isProvinsi()) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereNull('wilayah')
            ->when($user, fn ($q) => $q->orWhere('wilayah', $user->wilayah)));
    }
}
