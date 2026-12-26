<?php

namespace App\Services;

use App\Models\WhatsAppSession;

/**
 * C5/C6 — penerapan event status session WhatsApp (dari webhook atau Redis pub/sub).
 */
class WaSessionStatusService
{
    public function __construct(private readonly MonitoringService $monitoring) {}

    /**
     * @return array{session: WhatsAppSession, event: string}
     */
    public function handle(array $data): array
    {
        $session = WhatsAppSession::where('session_key', $data['session_key'])->first();

        if (! $session) {
            throw new \RuntimeException('Session tidak ditemukan');
        }

        $event = (string) $data['event'];
        $updates = [
            'last_status_event' => $event,
            'last_status_at' => now(),
        ];

        if ($event === 'ready' || ($event === 'change_state' && ($data['status'] ?? null) === 'ready')) {
            $updates['connected'] = true;
            $updates['connected_at'] = $session->connected_at ?? now();
            $updates['qr_code'] = null;
            if (! empty($data['phone'])) {
                $updates['wa_number'] = $data['phone'];
            }
            if (! empty($data['name'])) {
                $updates['wa_name'] = $data['name'];
            }
        } elseif (in_array($event, ['disconnected', 'auth_failed'], true)) {
            $updates['connected'] = false;
            $updates['connected_at'] = null;
            $updates['qr_code'] = null;
        } elseif ($event === 'qr') {
            $updates['connected'] = false;
        }

        $session->update($updates);

        if (in_array($event, ['disconnected', 'auth_failed'], true)) {
            $this->monitoring->alert(
                $event === 'auth_failed' ? 'WhatsApp auth gagal' : 'WhatsApp terputus',
                'Session '.$session->session_key.' ('.($session->wilayah ?? '-').'): '
                    .($data['reason'] ?? $data['status'] ?? $event)
                    .(! empty($data['will_reconnect']) ? ' — akan reconnect' : ' — perlu tindakan manual'),
                ['session_key' => $session->session_key, 'event' => $event, 'reason' => $data['reason'] ?? null],
                $event === 'auth_failed' ? 'critical' : 'warning'
            );
        }

        return ['session' => $session->fresh(), 'event' => $event];
    }
}
