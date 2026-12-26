<?php

namespace App\Console\Commands;

use App\Services\MonitoringService;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * H4 — Pemeriksaan kesehatan berkala + notifikasi.
 * Dijadwalkan tiap 5 menit di routes/console.php.
 */
class MonitorHealthCommand extends Command
{
    protected $signature = 'monitor:health {--no-alert : Hanya tampilkan status tanpa kirim alert}';

    protected $description = 'Cek kesehatan database, sidecar, antrean, penyimpanan, dan session WhatsApp';

    public function handle(MonitoringService $monitoring, WhatsAppService $wa): int
    {
        $problems = [];
        $rows = [];

        // 1. Database
        try {
            DB::select('SELECT 1');
            $rows[] = ['database', 'ok', 'Terhubung'];
        } catch (\Throwable $e) {
            $problems[] = ['Database tidak dapat diakses', $e->getMessage(), 'critical', ['component' => 'database']];
            $rows[] = ['database', 'error', $e->getMessage()];
        }

        // 2. WhatsApp sidecar
        $sidecarOnline = $wa->isSidecarOnline();
        $rows[] = ['wa_sidecar', $sidecarOnline ? 'ok' : 'error', $sidecarOnline ? 'Online' : 'Tidak dapat dihubungi'];
        if (! $sidecarOnline) {
            $problems[] = ['WA Sidecar offline', 'Sidecar tidak merespons health check', 'critical', ['component' => 'wa_sidecar']];
        }

        // 3. Penyimpanan
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($free !== false && $total && $total > 0) {
            $usedPercent = round((($total - $free) / $total) * 100, 1);
            $rows[] = ['storage', $usedPercent >= 90 ? 'warning' : 'ok', "{$usedPercent}% terpakai"];
            if ($usedPercent >= 90) {
                $problems[] = ['Penyimpanan hampir penuh', "Disk terpakai {$usedPercent}%", 'warning', ['component' => 'storage', 'used_percent' => $usedPercent]];
            }
        }

        // 4. Antrean & job gagal
        try {
            $pending = Queue::size();
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();
            $rows[] = ['queue', $failed > 10 ? 'warning' : 'ok', "pending={$pending}, failed_1h={$failed}"];
            if ($failed > 10) {
                $problems[] = ['Banyak job antrean gagal', "{$failed} job gagal dalam 1 jam terakhir", 'warning', ['component' => 'queue', 'failed' => $failed]];
            }
        } catch (\Throwable $e) {
            $rows[] = ['queue', 'info', 'Tabel antrean belum tersedia'];
        }

        // 5. Session WhatsApp
        try {
            $sessions = DB::table('whatsapp_sessions')->select('session_key', 'wilayah', 'connected', 'last_heartbeat')->get();
            foreach ($sessions as $session) {
                $stale = ! $session->last_heartbeat || Carbon::parse($session->last_heartbeat)->lt(now()->subMinutes(10));
                if (! $session->connected) {
                    $rows[] = ['wa_session:'.$session->wilayah, 'warning', 'Tidak terhubung'];
                    $problems[] = [
                        'WhatsApp wilayah '.($session->wilayah ?? '-').' tidak terhubung',
                        'Session '.$session->session_key.' berstatus terputus',
                        'warning',
                        ['component' => 'wa_session', 'session_key' => $session->session_key],
                    ];
                } elseif ($stale) {
                    $rows[] = ['wa_session:'.$session->wilayah, 'warning', 'Heartbeat basi'];
                } else {
                    $rows[] = ['wa_session:'.$session->wilayah, 'ok', 'Terhubung'];
                }
            }
        } catch (\Throwable $e) {
            $rows[] = ['wa_session', 'info', 'Tabel session belum tersedia'];
        }

        $this->table(['Komponen', 'Status', 'Keterangan'], $rows);

        if (! $this->option('no-alert')) {
            foreach ($problems as [$title, $message, $severity, $context]) {
                $monitoring->alert($title, $message, $context, $severity);
            }
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
