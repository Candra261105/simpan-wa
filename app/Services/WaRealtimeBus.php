<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * C1 — Redis pub/sub antara Laravel dan WA sidecar.
 *
 * Laravel mempublikasikan perintah (kirim pesan, typing, connect) ke channel
 * `simpan-wa:commands`; sidecar yang berlangganan mengeksekusinya.
 * Sidecar mempublikasikan event status ke `simpan-wa:events`; perintah
 * `wa:listen-events` di Laravel memprosesnya secara real-time.
 */
class WaRealtimeBus
{
    public function enabled(): bool
    {
        return (bool) config('services.wa_sidecar.redis.enabled', false);
    }

    public function commandChannel(): string
    {
        return (string) config('services.wa_sidecar.redis.command_channel', 'simpan-wa:commands');
    }

    public function eventChannel(): string
    {
        return (string) config('services.wa_sidecar.redis.event_channel', 'simpan-wa:events');
    }

    public function publishCommand(string $sessionKey, string $action, array $payload = []): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        return $this->publish($this->commandChannel(), array_merge([
            'action' => $action,
            'session_key' => $sessionKey,
            'sent_at' => now()->toIso8601String(),
        ], $payload));
    }

    private function publish(string $channel, array $payload): bool
    {
        try {
            $connection = Redis::connection('sidecar');
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

            // Predis & phpredis memiliki signature berbeda untuk PUBLISH.
            return (int) $connection->command('publish', [$channel, $json]) > 0;
        } catch (\Throwable $e) {
            Log::warning('WaRealtimeBus: gagal publish ke Redis', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
