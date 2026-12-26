<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Lease antartim (Front-style). Redis add bersifat atomik, TTL menghindari
 * percakapan terkunci permanen ketika tab/browser petugas ditutup mendadak.
 */
class ConversationLease
{
    public function claim(string $wilayah, string $contact, string $userId): bool
    {
        $key = 'conversation:lease:'.hash('sha256', $wilayah.'|'.$contact);

        return Cache::lock($key.':mutex', 5)->block(2, function () use ($key, $userId) {
            $owner = Cache::get($key);
            if ($owner !== null && $owner !== $userId) {
                return false;
            }
            Cache::put($key, $userId, 90);

            return true;
        });
    }
}
