<?php

namespace App\Models;

use App\Support\UserHierarchy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

/** @property string $id @property string $nama @property string $username @property string $password @property string $role @property string $level @property string|null $wilayah @property string|null $region_code @property string $status @property \Carbon\Carbon|null $last_login @property \Carbon\Carbon|null $last_active_at @property \Carbon\Carbon|null $created_at @property \Carbon\Carbon|null $updated_at */
class User extends Authenticatable
{
    use HasUuids, Notifiable, SoftDeletes;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'nama', 'username', 'password',
        'role', 'level', 'wilayah', 'region_code', 'status', 'last_login', 'last_active_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'last_login' => 'datetime',
        'last_active_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            // B5 — token akses dicabut saat user dihapus (soft maupun permanen)
            if (class_exists(PersonalAccessToken::class)
                && Schema::hasTable('personal_access_tokens')) {
                PersonalAccessToken::where('tokenable_type', $user->getMorphClass())
                    ->where('tokenable_id', $user->id)->delete();
            }

            // Sesi WA milik wilayah tetap hidup; alihkan kepemilikan ke user aktif lain.
            $successorId = static::where('wilayah', $user->wilayah)
                ->where('id', '!=', $user->id)
                ->where('status', 'aktif')
                ->orderBy('role')
                ->value('id');

            if ($successorId) {
                WhatsAppSession::where('user_id', $user->id)->update(['user_id' => $successorId]);
            }
        });
    }

    public function whatsappSession(): HasOne
    {
        return $this->hasOne(WhatsAppSession::class, 'wilayah', 'wilayah');
    }

    public function aiChatSessions(): HasMany
    {
        return $this->hasMany(AIChatSession::class);
    }

    public function chats(): HasMany
    {
        return $this->hasMany(Chat::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function loginLogs(): HasMany
    {
        return $this->hasMany(UserLoginLog::class);
    }

    public function isProvinsi(): bool
    {
        return $this->level === 'provinsi';
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin_provinsi', 'admin_kabkota']);
    }

    public function canManageUser(User $target): bool
    {
        return UserHierarchy::canManage($this, $target);
    }

    public function canViewUser(User $target): bool
    {
        return UserHierarchy::canView($this, $target);
    }

    public function roleRank(): int
    {
        return UserHierarchy::rank($this->role);
    }

    public function getWaSessionAttribute(): ?WhatsAppSession
    {
        return WhatsAppSession::forWilayah($this->wilayah)
            ?? WhatsAppSession::ensureForUser($this);
    }

    public function isWaConnected(): bool
    {
        return WhatsAppSession::connectedForWilayah($this->wilayah) !== null;
    }

    public function scopeVisibleTo($query, User $currentUser)
    {
        // Tetap tampilkan diri sendiri agar bisa diedit, tapi sembunyikan delete di UI
        // $query->where('id', '!=', $currentUser->id);

        $lowerRoles = array_keys(array_filter(
            UserHierarchy::RANKS,
            fn (int $rank) => $rank < $currentUser->roleRank()
        ));

        if (empty($lowerRoles)) {
            return $query->whereRaw('1 = 0');
        }

        $query->whereIn('role', $lowerRoles);

        if ($currentUser->role === 'admin_kabkota') {
            $query->where('wilayah', $currentUser->wilayah);
        }

        return $query;
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'aktif');
    }
}
