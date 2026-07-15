<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\ChatDailyStat;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ChatDailyStatService
{
    public function rebuildDate(CarbonInterface|string $date, ?string $wilayah = null): void
    {
        $day = is_string($date) ? now()->parse($date)->toDateString() : $date->toDateString();

        $query = Chat::query()
            ->select([
                'user_id', 'wilayah', 'region_code', 'direction',
                DB::raw('COUNT(*) as total_messages'),
                DB::raw('COUNT(DISTINCT contact_number) as unique_contacts'),
                DB::raw('SUM(CASE WHEN is_auto_replied = 1 THEN 1 ELSE 0 END) as auto_replies'),
                DB::raw('SUM(CASE WHEN message_type = "audio" AND direction = "inbound" THEN 1 ELSE 0 END) as voice_messages'),
                DB::raw('SUM(CASE WHEN is_voice_answer = 1 THEN 1 ELSE 0 END) as voice_answers'),
                DB::raw('SUM(COALESCE(audio_duration_seconds, 0)) as total_voice_duration_seconds'),
                DB::raw('SUM(CASE WHEN sentiment = "positif" THEN 1 ELSE 0 END) as sentiment_positif'),
                DB::raw('SUM(CASE WHEN sentiment = "netral" THEN 1 ELSE 0 END) as sentiment_netral'),
                DB::raw('SUM(CASE WHEN sentiment = "negatif" THEN 1 ELSE 0 END) as sentiment_negatif'),
                DB::raw('SUM(CASE WHEN is_auto_replied = 1 OR status = "replied" THEN 1 ELSE 0 END) as status_terjawab'),
                DB::raw('SUM(CASE WHEN status IN ("unread", "read") AND is_auto_replied = 0 THEN 1 ELSE 0 END) as status_dalam_proses'),
                DB::raw('SUM(CASE WHEN status = "forwarded" THEN 1 ELSE 0 END) as status_dialihkan'),
                DB::raw('SUM(COALESCE(response_time_seconds, 0)) as total_response_time_seconds'),
                DB::raw('SUM(CASE WHEN response_time_seconds IS NOT NULL THEN 1 ELSE 0 END) as response_time_count'),
                DB::raw('MIN(response_time_seconds) as fastest_response_time_seconds'),
                DB::raw('MAX(response_time_seconds) as slowest_response_time_seconds'),
            ])
            ->whereDate('timestamp', $day)
            ->when($wilayah, fn ($q) => $q->where('wilayah', $wilayah))
            ->groupBy('user_id', 'wilayah', 'region_code', 'direction');

        if ($wilayah) {
            ChatDailyStat::whereDate('stat_date', $day)->where('wilayah', $wilayah)->delete();
        } else {
            ChatDailyStat::whereDate('stat_date', $day)->delete();
        }

        $query->get()->each(function ($row) use ($day) {
            ChatDailyStat::create([
                'stat_date' => $day,
                'user_id' => $row->user_id,
                'wilayah' => $row->wilayah,
                'region_code' => $row->region_code,
                'direction' => $row->direction,
                'total_messages' => (int) $row->total_messages,
                'unique_contacts' => (int) $row->unique_contacts,
                'auto_replies' => (int) $row->auto_replies,
                'voice_messages' => (int) $row->voice_messages,
                'voice_answers' => (int) $row->voice_answers,
                'total_voice_duration_seconds' => (int) $row->total_voice_duration_seconds,
                'sentiment_positif' => (int) $row->sentiment_positif,
                'sentiment_netral' => (int) $row->sentiment_netral,
                'sentiment_negatif' => (int) $row->sentiment_negatif,
                'status_terjawab' => (int) $row->status_terjawab,
                'status_dalam_proses' => (int) $row->status_dalam_proses,
                'status_dialihkan' => (int) $row->status_dialihkan,
                'total_response_time_seconds' => (int) $row->total_response_time_seconds,
                'response_time_count' => (int) $row->response_time_count,
                'fastest_response_time_seconds' => $row->fastest_response_time_seconds,
                'slowest_response_time_seconds' => $row->slowest_response_time_seconds,
            ]);
        });
    }
}
