<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** @property int $id @property string $stat_date @property string|null $user_id @property string|null $wilayah @property string|null $region_code @property string $direction @property int $total_messages @property int $unique_contacts @property int $auto_replies @property int $voice_messages @property int $voice_answers @property int $total_voice_duration_seconds @property int $sentiment_positif @property int $sentiment_netral @property int $sentiment_negatif @property int $status_terjawab @property int $status_dalam_proses @property int $status_dialihkan @property int|null $total_response_time_seconds @property int|null $response_time_count @property int|null $fastest_response_time_seconds @property int|null $slowest_response_time_seconds @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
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
