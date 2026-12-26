<?php

namespace App\Support;

use App\Models\Chat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Blind index pencarian teks untuk kolom PII terenkripsi pada `chats`.
 *
 * Isi pesan, transkripsi, dan nama kontak disimpan terenkripsi (AES-256-CBC)
 * sehingga tidak bisa di-LIKE. Setiap kata dinormalisasi lalu di-HMAC-SHA256
 * dan disimpan di `chat_search_tokens` (satu arah). Pencarian kata dilakukan
 * dengan mencocokkan hash token, tanpa pernah mengekspos plaintext di index.
 */
class ChatSearchIndex
{
    private const MIN_TOKEN_LENGTH = 2;

    private const MAX_TOKENS_PER_CHAT = 400;

    public static function tokenHash(string $token): string
    {
        return hash_hmac('sha256', 'search|'.mb_strtolower($token), (string) config('app.key'));
    }

    /**
     * Pecah teks menjadi token unik (kata >= 2 karakter).
     *
     * @return list<string>
     */
    public static function tokenize(string $text): array
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? '';
        $parts = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $tokens = [];
        foreach ($parts as $part) {
            if (mb_strlen($part) >= self::MIN_TOKEN_LENGTH) {
                $tokens[$part] = true;
            }
        }

        return array_keys($tokens);
    }

    /**
     * Token hash untuk sebuah query (semua kata bermakna).
     *
     * @return list<string>
     */
    public static function tokensForQuery(string $query): array
    {
        // Nomor yang diberi spasi/tanda hubung tetap satu token kanonis.
        if (preg_match('/^[+\d\s().-]+$/', trim($query))) {
            $digits = PhoneNumber::normalize($query);

            return $digits === '' ? [] : [self::tokenHash($digits)];
        }
        $hashes = [];

        foreach (self::tokenize($query) as $token) {
            $hashes[] = self::tokenHash($token);
        }

        // Nomor telepon: cocokkan token penuh maupun beberapa akhiran digit.
        $digits = preg_replace('/\D+/', '', $query) ?? '';
        if (strlen($digits) >= 4) {
            $hashes[] = self::tokenHash($digits);
            $normalized = PhoneNumber::normalize($digits);
            if ($normalized !== '') {
                $hashes[] = self::tokenHash($normalized);
                if (str_starts_with($normalized, '62')) {
                    $hashes[] = self::tokenHash('0'.substr($normalized, 2));
                }
            }
        }

        return array_values(array_unique($hashes));
    }

    /**
     * Token untuk indeks satu chat (dari plaintext model).
     *
     * @return list<string>
     */
    public static function tokensForChat(Chat $chat): array
    {
        $hashes = [];

        foreach (['message', 'transcription', 'contact_name'] as $field) {
            $value = $chat->getAttribute($field);
            if (is_string($value) && $value !== '') {
                foreach (self::tokenize($value) as $token) {
                    $hashes[] = self::tokenHash($token);
                }
            }
        }

        $number = $chat->getAttribute('contact_number');
        if (is_string($number) && $number !== '') {
            $digits = preg_replace('/\D+/', '', $number) ?? '';
            if (strlen($digits) >= 4) {
                $hashes[] = self::tokenHash($digits);
                $hashes[] = self::tokenHash('+'.$digits);
                $hashes[] = self::tokenHash(substr($digits, -4));
                if (strlen($digits) >= 6) {
                    $hashes[] = self::tokenHash(substr($digits, -6));
                }
                if (strlen($digits) >= 8) {
                    $hashes[] = self::tokenHash(substr($digits, -8));
                }
                $normalized = PhoneNumber::normalize($digits);
                if ($normalized !== '') {
                    $hashes[] = self::tokenHash($normalized);
                    if (str_starts_with($normalized, '62')) {
                        $hashes[] = self::tokenHash('0'.substr($normalized, 2));
                    }
                }
            }
        }

        $hashes = array_values(array_unique($hashes));

        return array_slice($hashes, 0, self::MAX_TOKENS_PER_CHAT);
    }

    /**
     * Sinkronkan token index untuk satu chat. Gagal tidak boleh memutus alur simpan chat.
     */
    public static function sync(Chat $chat): bool
    {
        try {
            $tokens = self::tokensForChat($chat);

            $now = now();
            $rows = array_map(fn (string $token) => [
                'chat_id' => $chat->id,
                'token' => $token,
                'created_at' => $now,
            ], $tokens);

            DB::transaction(function () use ($chat, $rows) {
                DB::table('chat_search_tokens')->where('chat_id', $chat->id)->delete();
                foreach (array_chunk($rows, 100) as $chunk) {
                    DB::table('chat_search_tokens')->insertOrIgnore($chunk);
                }
            });

            return true;
        } catch (\Throwable $e) {
            Log::debug('ChatSearchIndex: sinkronisasi token gagal', [
                'chat_id' => $chat->id ?? null,
                'error_type' => $e::class,
            ]);

            return false;
        }
    }

    public static function remove(string $chatId): void
    {
        try {
            DB::table('chat_search_tokens')->where('chat_id', $chatId)->delete();
        } catch (\Throwable) {
            // abaikan
        }
    }
}
