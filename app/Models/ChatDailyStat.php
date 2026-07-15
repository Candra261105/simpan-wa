<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatDailyStat extends Model
{
    protected $fillable = [
        'stat_date', 'user_id', 'wilayah', 'region_code', 'direction',
        'total_messages', 'unique_contacts', 'auto_replies', 'voice_messages',
        'voice_answers', 'total_voice_duration_seconds', 'sentiment_positif',
        'sentiment_netral', 'sentiment_negatif', 'status_terjawab',
        'status_dalam_proses', 'status_dialihkan', 'total_response_time_seconds',
        'response_time_count', 'fastest_response_time_seconds', 'slowest_response_time_seconds',
    ];

    protected $casts = [
        'stat_date' => 'date',
    ];
}
