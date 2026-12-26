<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatTemplate extends Model
{
    protected $table = 'chat_templates';

    protected $fillable = [
        'title',
        'content',
        'category',
        'keywords',
        'variables',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'keywords'   => 'array',
        'variables'  => 'array',
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];
}
