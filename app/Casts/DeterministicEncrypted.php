<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/**
 * A2 — Enkripsi deterministik untuk nomor kontak.
 *
 * Ciphertext selalu sama untuk plaintext yang sama sehingga WHERE kesamaan,
 * GROUP BY, DISTINCT, dan JOIN antar-kolom contact_number tetap berfungsi.
 * Pencarian parsial (LIKE) tidak didukung pada data terenkripsi.
 */
class DeterministicEncrypted implements CastsAttributes
{
    public const PREFIX = 'enc:d2:';

    private static function rawKey(): string
    {
        $appKey = (string) config('app.key');
        if ($appKey === '') {
            throw new \RuntimeException('APP_KEY wajib diisi sebelum mengenkripsi data.');
        }
        $decoded = str_starts_with($appKey, 'base64:')
            ? base64_decode(substr($appKey, 7), true)
            : $appKey;

        return hash('sha256', ($decoded ?: $appKey).'|simpan-wa-pii-v1', true);
    }

    public static function encryptValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (str_starts_with($value, self::PREFIX)) {
            return $value;
        }

        $key = self::rawKey();
        $iv = substr(hash_hmac('sha256', $value, $key, true), 0, 16);
        $cipher = openssl_encrypt($value, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        if ($cipher === false) {
            throw new \RuntimeException('Gagal mengenkripsi nomor kontak');
        }

        $mac = hash_hmac('sha256', $iv.$cipher, hash('sha256', $key.'|authentication', true), true);

        return self::PREFIX.base64_encode($iv.$mac.$cipher);
    }

    public static function decryptValue(?string $value): ?string
    {
        $legacy = is_string($value) && str_starts_with($value, 'enc:d1:');
        if ($value === null || (! str_starts_with($value, self::PREFIX) && ! $legacy)) {
            // Data legacy plaintext — tetap bisa dibaca.
            return $value;
        }

        $raw = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < ($legacy ? 32 : 64)) {
            throw new DecryptException('Ciphertext nomor kontak tidak valid.');
        }

        $iv = substr($raw, 0, 16);
        if ($legacy) {
            $cipher = substr($raw, 16);
        } else {
            $mac = substr($raw, 16, 32);
            $cipher = substr($raw, 48);
            $expected = hash_hmac('sha256', $iv.$cipher,
                hash('sha256', self::rawKey().'|authentication', true), true);
            if (! hash_equals($expected, $mac)) {
                throw new DecryptException('Autentikasi ciphertext nomor kontak gagal.');
            }
        }

        $plain = openssl_decrypt($cipher, 'aes-256-cbc', self::rawKey(), OPENSSL_RAW_DATA, $iv);

        if ($plain === false) {
            throw new DecryptException('Dekripsi nomor kontak gagal.');
        }

        return $plain;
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
