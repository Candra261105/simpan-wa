<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property string $id @property string|null $wa_message_id @property string|null $dedup_hash @property string|null $replied_to_id @property string|null $user_id @property string $contact_number @property string $contact_name @property string $message @property string $direction @property string $status @property string|null $wilayah @property string|null $region_code @property string|null $screenshot_path @property bool $is_auto_replied @property bool $is_group @property int|null $frustration_count @property string|null $sentiment @property \Carbon\Carbon|null $timestamp @property string|null $message_type @property string|null $media_path @property string|null $transcription @property string|null $ai_summary @property bool $needs_voice_reply @property int|null $response_time_seconds @property bool $is_first_reply @property \Carbon\Carbon|null $replied_at @property bool $is_voice_question @property bool $is_voice_answer @property string|null $tts_audio_path @property int|null $audio_duration_seconds @property array|null $metadata @property string|null $intent_category @property string|null $urgency_level @property array|null $topic_tags @property array|null $extracted_entities @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class Chat extends Model
{
    use HasUuids;

    protected $keyType   = 'string';
    public    $incrementing = false;

    protected $fillable = [
        'id', 'wa_message_id', 'dedup_hash', 'replied_to_id', 'user_id', 'contact_number', 'contact_name',
        'message', 'direction', 'status', 'wilayah', 'region_code',
        'screenshot_path', 'is_auto_replied', 'is_group', 'frustration_count',
        'sentiment', 'timestamp', 'message_type',
        'media_path', 'transcription', 'ai_summary', 'needs_voice_reply',
        'response_time_seconds', 'is_first_reply', 'replied_at',
        'is_voice_question', 'is_voice_answer', 'tts_audio_path', 'audio_duration_seconds',
        'metadata', 'intent_category', 'urgency_level', 'topic_tags', 'extracted_entities',
    ];

    public function getScreenshotUrlAttribute(): ?string
    {
        return $this->screenshot_path ? asset('storage/' . $this->screenshot_path) : null;
    }

    protected $casts = [
        'timestamp'          => 'datetime',
        'is_auto_replied'    => 'boolean',
        'is_group'           => 'boolean',
        'needs_voice_reply'  => 'boolean',
        'is_first_reply'     => 'boolean',
        'is_voice_question'  => 'boolean',
        'is_voice_answer'    => 'boolean',
        'replied_at'         => 'datetime',
        'metadata'           => 'array',
        'topic_tags'         => 'array',
        'extracted_entities' => 'array',
    ];

    // ── Relationships ──────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repliedTo(): BelongsTo
    {
        return $this->belongsTo(Chat::class, 'replied_to_id');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(MessageTag::class, 'chat_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Chat::class, 'replied_to_id');
    }

    // ── Scopes ────────────────────────────────────────────────

    /**
     * Scope data chat sesuai hak akses wilayah:
     * - Provinsi  → semua wilayah (tidak ada filter)
     * - Kabupaten/Kota → hanya chat dari wilayah user (semua petugas di wilayah tersebut)
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->isProvinsi()) {
            return $query;
        }

        return $query->where('wilayah', $user->wilayah);
    }

    /**
     * Filter langsung berdasarkan string wilayah.
     */
    public function scopeForWilayah($query, ?string $wilayah)
    {
        if ($wilayah === null) {
            return $query;
        }
        return $query->where('wilayah', $wilayah);
    }

    public function scopeInbound($query)
    {
        return $query->where('direction', 'inbound');
    }

    public function scopeUnread($query)
    {
        return $query->where('status', 'unread');
    }

    public function scopeToday($query)
    {
        return $query->whereDate('timestamp', today());
    }

    public function scopeFirstReplies($query)
    {
        return $query->where('direction', 'outbound')->where('is_first_reply', true);
    }

    public function scopeWithResponseTime($query)
    {
        return $query->whereNotNull('response_time_seconds');
    }

    public function scopeRepliedByAuto($query)
    {
        return $query->where('direction', 'outbound')->where('is_auto_replied', true);
    }

    public function scopeRepliedByManual($query)
    {
        return $query->where('direction', 'outbound')->where('is_auto_replied', false);
    }

    public function scopeVoiceQuestions($query)
    {
        return $query->where('is_voice_question', true);
    }

    public function scopeVoiceAnswers($query)
    {
        return $query->where('is_voice_answer', true);
    }

    // ── Computed ───────────────────────────────────────────────

    public function isVoice(): bool
    {
        return $this->message_type === 'audio';
    }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->media_path ? asset('storage/' . $this->media_path) : null;
    }

    public function getFormattedResponseTimeAttribute(): ?string
    {
        if (! $this->response_time_seconds) {
            return null;
        }

        $seconds = $this->response_time_seconds;
        
        if ($seconds < 60) {
            return "{$seconds} detik";
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return $remainingSeconds > 0 ? "{$minutes}m {$remainingSeconds}s" : "{$minutes} menit";
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $minutes > 0 ? "{$hours}j {$minutes}m" : "{$hours} jam";
        }
    }

    public function getFormattedAudioDurationAttribute(): ?string
    {
        if (! $this->audio_duration_seconds) {
            return null;
        }

        $seconds = $this->audio_duration_seconds;
        
        if ($seconds < 60) {
            return "{$seconds} detik";
        } else {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return $remainingSeconds > 0 ? "{$minutes}:{$remainingSeconds}" : "{$minutes} menit";
        }
    }

    public function getTtsAudioUrlAttribute(): ?string
    {
        return $this->tts_audio_path ? asset('storage/' . $this->tts_audio_path) : null;
    }
}
