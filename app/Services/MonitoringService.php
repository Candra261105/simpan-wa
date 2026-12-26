<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * H4 — Notifikasi & pemantauan terpusat.
 *
 * Semua alert (sidecar mati, WA terputus, antrean menumpuk, provider AI gagal)
 * dikirim lewat layanan ini: selalu tercatat di log terstruktur dan, bila
 * ALERT_WEBHOOK_URL diatur, dikirim ke webhook (Slack/Discord/Google Chat/ntfy).
 */
class MonitoringService
{
    /**
     * @param  string  $title  Judul singkat gangguan
     * @param  string  $message  Detail gangguan
     * @param  array  $context  Konteks tambahan (session_key, queue, dsb.)
     * @param  string  $severity  info|warning|critical
     */
    public function alert(string $title, string $message, array $context = [], string $severity = 'warning'): bool
    {
        $fingerprint = sha1($title.'|'.($context['session_key'] ?? '').'|'.($context['component'] ?? ''));
        $cooldown = max(1, (int) config('services.monitoring.alert_cooldown_min', 30));
        $cacheKey = 'monitoring:alert:'.$fingerprint;

        if (! Cache::add($cacheKey, true, now()->addMinutes($cooldown))) {
            Log::debug('MonitoringService: alert dalam masa cooldown, dilewati', [
                'title' => $title,
                'severity' => $severity,
            ]);

            return false;
        }

        Log::log($severity === 'critical' ? 'critical' : ($severity === 'info' ? 'info' : 'warning'), '[ALERT] '.$title, [
            'message' => $message,
            'severity' => $severity,
            'context' => $context,
        ]);

        $webhookUrl = trim((string) config('services.monitoring.alert_webhook_url', ''));

        if ($webhookUrl === '') {
            return true;
        }

        $payload = [
            'title' => $title,
            'message' => $message,
            'severity' => $severity,
            // Kompatibel dengan Slack, Discord, Matermost, dan webhook generik.
            'text' => sprintf('[%s] %s — %s', strtoupper($severity), $title, $message),
            'context' => $context,
            'timestamp' => now()->toIso8601String(),
        ];

        try {
            Http::timeout(5)->withHeaders(['Content-Type' => 'application/json'])
                ->post($webhookUrl, $payload)->throw();

            return true;
        } catch (\Throwable $e) {
            Cache::forget($cacheKey);
            Log::warning('MonitoringService: gagal mengirim webhook alert', [
                'title' => $title,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
