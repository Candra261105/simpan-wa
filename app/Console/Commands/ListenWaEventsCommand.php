<?php

namespace App\Console\Commands;

use App\Services\WaRealtimeBus;
use App\Services\WaSessionStatusService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * C1/C6 — Berlangganan event realtime dari WA sidecar melalui Redis pub/sub.
 * Jalankan sebagai proses terpisah (pm2/supervisor): php artisan wa:listen-events
 */
class ListenWaEventsCommand extends Command
{
    protected $signature = 'wa:listen-events';

    protected $description = 'Dengarkan event status WhatsApp dari sidecar melalui Redis pub/sub';

    public function handle(WaRealtimeBus $bus, WaSessionStatusService $statusService): int
    {
        if (! $bus->enabled()) {
            $this->warn('SIDECAR_REDIS_ENABLED=false — pub/sub tidak aktif.');

            return self::SUCCESS;
        }

        $channel = $bus->eventChannel();
        $this->info("🎧 Mendengarkan event WA di channel Redis: {$channel}");

        try {
            Redis::connection('sidecar')->subscribe([$channel], function (string $message, ?string $channel = null) use ($statusService) {
                $payload = json_decode($message, true);

                if (! is_array($payload) || empty($payload['session_key']) || empty($payload['event'])) {
                    return;
                }

                try {
                    $result = $statusService->handle($payload);
                    Log::info('WA event via Redis diproses', [
                        'session_key' => $payload['session_key'],
                        'event' => $result['event'],
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('WA event via Redis gagal diproses', [
                        'error' => $e->getMessage(),
                        'event' => $payload['event'] ?? null,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            $this->error('Gagal berlangganan Redis: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
