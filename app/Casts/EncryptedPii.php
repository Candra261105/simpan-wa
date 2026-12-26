<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * A2 — Enkripsi PII dengan IV acak (AES-256-CBC via APP_KEY).
 *
 * Nilai lama yang masih plaintext (sebelum migrasi enkripsi) tetap dapat dibaca
 * dan akan terenkripsi saat record disimpan ulang (lihat `chats:encrypt-pii`).
 */
class EncryptedPii implements CastsAttributes
{
    public const PREFIX = 'enc:v1:';

    public static function encryptValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (str_starts_with($value, self::PREFIX)) {
            return $value;
        }

        return self::PREFIX.Crypt::encryptString($value);
    }

    public static function decryptValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! str_starts_with($value, self::PREFIX)) {
            // Data legacy plaintext — tetap bisa dibaca.
            return $value;
        }

        return Crypt::decryptString(substr($value, strlen(self::PREFIX)));
    }

    /**
     * Hash deterministik untuk pencarian kesamaan (mis. dedup pesan).
     */
    public static function hashValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::decryptValue($value === null ? null : (string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::encryptValue((string) $value);
    }
}
