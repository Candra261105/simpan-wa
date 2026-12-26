<?php

namespace App\Models;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use App\Models\Builders\ChatBuilder;
use App\Support\ChatSearchIndex;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property string $id @property string|null $wa_message_id @property string|null $dedup_hash @property string|null $replied_to_id @property string|null $user_id @property string $contact_number @property string $contact_name @property string $message @property string $direction @property string $status @property string|null $wilayah @property string|null $region_code @property string|null $screenshot_path @property bool $is_auto_replied @property bool $is_group @property int|null $frustration_count @property string|null $sentiment @property \Carbon\Carbon|null $timestamp @property string|null $message_type @property string|null $media_path @property string|null $transcription @property string|null $ai_summary @property bool $needs_voice_reply @property int|null $response_time_seconds @property bool $is_first_reply @property \Carbon\Carbon|null $replied_at @property bool $is_voice_question @property bool $is_voice_answer @property string|null $tts_audio_path @property int|null $audio_duration_seconds @property array|null $metadata @property string|null $intent_category @property string|null $urgency_level @property array|null $topic_tags @property array|null $extracted_entities @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class Chat extends Model
{
    use HasUuids, SoftDeletes;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'wa_message_id', 'dedup_hash', 'replied_to_id', 'user_id', 'contact_number', 'contact_name',
        'message', 'direction', 'status', 'priority', 'needs_human', 'assigned_to', 'escalated_at', 'wilayah', 'region_code',
        'screenshot_path', 'is_auto_replied', 'is_group', 'frustration_count',
        'sentiment', 'timestamp', 'message_type',
        'media_path', 'transcription', 'ai_summary', 'needs_voice_reply',
        'response_time_seconds', 'is_first_reply', 'replied_at',
        'is_voice_question', 'is_voice_answer', 'tts_audio_path', 'audio_duration_seconds',
        'metadata', 'intent_category', 'urgency_level', 'topic_tags', 'extracted_entities',
    ];

    public function getScreenshotUrlAttribute(): ?string
    {
        return $this->screenshot_path ? asset('storage/'.$this->screenshot_path) : null;
    }

    protected $casts = [
        // A2 — enkripsi PII di kolom chats
        'contact_number' => DeterministicEncrypted::class,
        'contact_name' => EncryptedPii::class,
        'message' => EncryptedPii::class,
        'transcription' => EncryptedPii::class,
        'ai_summary' => EncryptedPii::class,
        'timestamp' => 'datetime',
        'is_auto_replied' => 'boolean',
        'needs_human' => 'boolean',
        'escalated_at' => 'datetime',
        'is_group' => 'boolean',
        'needs_voice_reply' => 'boolean',
        'is_first_reply' => 'boolean',
        'is_voice_question' => 'boolean',
        'is_voice_answer' => 'boolean',
        'replied_at' => 'datetime',
        'metadata' => 'array',
        'topic_tags' => 'array',
        'extracted_entities' => 'array',
    ];

    public function newEloquentBuilder($query): ChatBuilder
    {
        return new ChatBuilder($query);
    }

    protected static function booted(): void
    {
        static::saving(function (Chat $chat) {
            // Hash isi pesan untuk dedup/pencarian kesamaan pada data terenkripsi.
            $message = $chat->getAttribute('message');
            if ($message !== null) {
                $chat->setAttribute('message_hash', EncryptedPii::hashValue((string) $message));
            }
        });

        static::saved(function (Chat $chat) {
            $dirty = $chat->getChanges();
            if (array_intersect(array_keys($dirty), ['message', 'transcription', 'contact_name', 'contact_number']) !== []
                || $chat->wasRecentlyCreated) {
                ChatSearchIndex::sync($chat);
            }
        });

        static::forceDeleted(function (Chat $chat) {
            ChatSearchIndex::remove((string) $chat->id);
        });
    }

    /**
     * Pencarian teks terenkripsi lewat blind index (semua kata harus cocok)
     * ditambah pencocokan nomor telepon penuh (deterministik).
     */
    public function scopeTextSearch($query, string $term)
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        $tokens = ChatSearchIndex::tokensForQuery($term);

        return $query->where(function ($q) use ($tokens, $term) {
            if ($tokens !== []) {
                $q->whereIn('id', function ($sub) use ($tokens) {
                    $sub->select('chat_id')
                        ->from('chat_search_tokens')
                        ->whereIn('token', $tokens)
                        ->groupBy('chat_id')
                        ->havingRaw('COUNT(DISTINCT token) >= ?', [min(count($tokens), max(1, count(array_unique($tokens))))]);
                });
            }

            $normalized = PhoneNumber::normalize($term);
            if (PhoneNumber::isValidMobile($normalized)) {
                $q->orWhere('contact_number', $normalized);
            }

            if ($tokens === [] && ! PhoneNumber::isValidMobile($normalized)) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Pencarian di mana salah satu kata cocok (dipakai filter kategori).
     *
     * @param  array<int, string>  $terms
     */
    public function scopeTextSearchAny($query, array $terms)
    {
        $tokens = [];
        foreach ($terms as $term) {
            foreach (self::tokenizeForQuery($term) as $token) {
                $tokens[] = $token;
            }
        }
        $tokens = array_values(array_unique($tokens));

        if ($tokens === []) {
            return $query;
        }

        return $query->whereIn('id', function ($sub) use ($tokens) {
            $sub->select('chat_id')
                ->from('chat_search_tokens')
                ->whereIn('token', $tokens);
        });
    }

    private static function tokenizeForQuery(string $term): array
    {
        $hashes = [];
        foreach (ChatSearchIndex::tokenize($term) as $token) {
            $hashes[] = ChatSearchIndex::tokenHash($token);
        }

        return $hashes;
    }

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

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ChatNote::class, 'chat_id');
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

    public function scopeNeedsHuman($query)
    {
        return $query->where('needs_human', true);
    }

    public function scopeHighPriority($query)
    {
        return $query->whereIn('priority', ['high', 'urgent']);
    }

    // ── Computed ───────────────────────────────────────────────

    public function isVoice(): bool
    {
        return $this->message_type === 'audio';
    }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->media_path ? asset('storage/'.$this->media_path) : null;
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
        return $this->tts_audio_path ? asset('storage/'.$this->tts_audio_path) : null;
    }
}
