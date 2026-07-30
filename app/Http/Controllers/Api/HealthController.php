<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __construct(
        private readonly WhatsAppService $wa
    ) {}

    /**
     * Health check endpoint untuk monitoring.
     * Digunakan untuk uptime monitoring dan alerting.
     */
    public function index(): JsonResponse
    {
        $checks = [];
        $overallStatus = 'healthy';
        $startTime = microtime(true);

        // Check 1: Database Connection
        try {
            DB::connection()->getPdo();
            $dbVersion = DB::select('SELECT VERSION() as version')[0]->version ?? 'Unknown';
            $checks['database'] = [
                'status' => 'ok',
                'message' => 'Connected',
                'version' => $dbVersion,
                'response_time' => $this->measureResponseTime(fn() => DB::connection()->getPdo()),
            ];
        } catch (\Throwable $e) {
            $checks['database'] = [
                'status' => 'error',
                'message' => 'Connection failed',
                'error' => $e->getMessage(),
            ];
            $overallStatus = 'unhealthy';
        }

        // Check 2: Cache System
        try {
            $testKey = 'health_check_' . time();
            Cache::put($testKey, 'test', 5);
            $retrieved = Cache::get($testKey);
            Cache::forget($testKey);
            
            $checks['cache'] = [
                'status' => $retrieved === 'test' ? 'ok' : 'warning',
                'message' => $retrieved === 'test' ? 'Working' : 'Not working properly',
                'driver' => config('cache.default'),
                'response_time' => $this->measureResponseTime(fn() => Cache::get($testKey)),
            ];
        } catch (\Throwable $e) {
            $checks['cache'] = [
                'status' => 'error',
                'message' => 'Cache failed',
                'error' => $e->getMessage(),
            ];
        }

        // Check 3: WhatsApp Sidecar
        try {
            $sidecarOnline = $this->wa->isSidecarOnline();
            $checks['whatsapp_sidecar'] = [
                'status' => $sidecarOnline ? 'ok' : 'warning',
                'message' => $sidecarOnline ? 'Online' : 'Offline or unreachable',
                'url' => config('services.wa_sidecar.url'),
                'response_time' => $this->measureResponseTime(fn() => $this->wa->isSidecarOnline()),
            ];
            
            if (!$sidecarOnline) {
                $overallStatus = 'degraded';
            }
        } catch (\Throwable $e) {
            $checks['whatsapp_sidecar'] = [
                'status' => 'error',
                'message' => 'Check failed',
                'error' => $e->getMessage(),
            ];
            $overallStatus = 'degraded';
        }

        // Check 4: Storage
        try {
            $storagePath = storage_path();
            $diskSpace = disk_free_space($storagePath);
            $diskTotal = disk_total_space($storagePath);
            $diskUsedPercent = round((($diskTotal - $diskSpace) / $diskTotal) * 100, 2);
            
            $checks['storage'] = [
                'status' => $diskUsedPercent < 90 ? 'ok' : 'warning',
                'message' => "Disk usage: {$diskUsedPercent}%",
                'free_space' => $this->formatBytes($diskSpace),
                'total_space' => $this->formatBytes($diskTotal),
                'used_percent' => $diskUsedPercent,
            ];
            
            if ($diskUsedPercent >= 95) {
                $overallStatus = 'degraded';
            }
        } catch (\Throwable $e) {
            $checks['storage'] = [
                'status' => 'error',
                'message' => 'Storage check failed',
                'error' => $e->getMessage(),
            ];
        }

        // Check 5: Queue System
        $checks['queue'] = [
            'status' => 'info',
            'driver' => config('queue.default'),
            'message' => config('queue.default') === 'sync' 
                ? 'Running synchronously (not recommended for production)' 
                : 'Queue worker required',
        ];

        // Response Time
        $totalResponseTime = round((microtime(true) - $startTime) * 1000, 2);

        return response()->json([
            'status' => $overallStatus,
            'timestamp' => now()->toIso8601String(),
            'response_time_ms' => $totalResponseTime,
            'system' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()::VERSION,
                'environment' => app()->environment(),
            ],
            'checks' => $checks,
        ]);
    }

    /**
     * Detailed statistics untuk monitoring dashboard.
     */
    public function stats(): JsonResponse
    {
        try {
            // Database stats
            $dbStats = [
                'total_chats' => DB::table('chats')->count(),
                'total_users' => DB::table('users')->where('status', 'aktif')->count(),
                'active_sessions' => DB::table('whatsapp_sessions')->where('connected', true)->count(),
                'today_messages' => DB::table('chats')->whereDate('timestamp', today())->count(),
                'unread_messages' => DB::table('chats')->where('status', 'unread')->count(),
            ];

            // Memory usage
            $memoryUsage = memory_get_usage(true);
            $memoryPeak = memory_get_peak_usage(true);
            $memoryLimit = ini_get('memory_limit');

            return response()->json([
                'status' => 'ok',
                'database' => $dbStats,
                'memory' => [
                    'current' => $this->formatBytes($memoryUsage),
                    'peak' => $this->formatBytes($memoryPeak),
                    'limit' => $memoryLimit,
                ],
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simple ping endpoint untuk uptime monitoring.
     */
    public function ping(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'message' => 'pong',
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Measure response time of a callable.
     */
    private function measureResponseTime(callable $callback): float
    {
        $start = microtime(true);
        try {
            $callback();
        } catch (\Throwable $e) {
            // Ignore errors, just measure time
        }
        return round((microtime(true) - $start) * 1000, 2);
    }

    /**
     * Format bytes to human-readable size.
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}
