<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ValidateImplementationCommand extends Command
{
    protected $signature = 'validate:implementation';
    protected $description = 'Validate semua implementasi 85% → 100%';

    public function handle(): int
    {
        $this->info('🔍 Validating CORTEX-PST Implementation...');
        $this->newLine();

        $tests = [
            '1. Real-time Broadcasting' => $this->validateBroadcasting(),
            '2. Health Monitoring' => $this->validateHealth(),
            '3. Backup System' => $this->validateBackup(),
            '4. Cache Service' => $this->validateCache(),
            '5. Analytics Service' => $this->validateAnalytics(),
            '6. Routes' => $this->validateRoutes(),
            '7. Scheduled Tasks' => $this->validateSchedule(),
        ];

        $passed = 0;
        $failed = 0;

        foreach ($tests as $name => $result) {
            if ($result['status']) {
                $this->components->info("✅ {$name}");
                if (!empty($result['details'])) {
                    $this->line("   " . $result['details']);
                }
                $passed++;
            } else {
                $this->components->error("❌ {$name}");
                $this->line("   Error: " . $result['error']);
                $failed++;
            }
        }

        $this->newLine();
        $this->info("📊 Results: {$passed} passed, {$failed} failed");
        
        if ($failed === 0) {
            $this->components->info('🎉 All validations passed! System is 100% ready.');
            return Command::SUCCESS;
        } else {
            $this->components->warn('⚠️ Some validations failed. Check details above.');
            return Command::FAILURE;
        }
    }

    private function validateBroadcasting(): array
    {
        try {
            // Check if broadcasting classes exist
            if (!class_exists(\App\Events\NewChatMessageEvent::class)) {
                return ['status' => false, 'error' => 'NewChatMessageEvent class not found'];
            }
            
            if (!class_exists(\App\Events\MonitoringStatsUpdatedEvent::class)) {
                return ['status' => false, 'error' => 'MonitoringStatsUpdatedEvent class not found'];
            }

            $driver = config('broadcasting.default');
            
            return [
                'status' => true,
                'details' => "Broadcasting driver: {$driver}"
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    private function validateHealth(): array
    {
        try {
            // Check if health controller exists
            if (!class_exists(\App\Http\Controllers\Api\HealthController::class)) {
                return ['status' => false, 'error' => 'HealthController not found'];
            }

            // Check if health view exists
            $viewPath = resource_path('views/health/index.blade.php');
            if (!file_exists($viewPath)) {
                return ['status' => false, 'error' => 'Health view not found'];
            }
            
            return [
                'status' => true,
                'details' => 'Health endpoints and views available'
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    private function validateBackup(): array
    {
        try {
            // Check if backup command exists
            if (!class_exists(\App\Console\Commands\DatabaseBackupCommand::class)) {
                return ['status' => false, 'error' => 'DatabaseBackupCommand not found'];
            }

            // Check backup directory
            $backupDir = storage_path('app/backups');
            if (!is_dir($backupDir)) {
                mkdir($backupDir, 0755, true);
            }

            return [
                'status' => true,
                'details' => "Backup directory: {$backupDir}"
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    private function validateCache(): array
    {
        try {
            // Check if cache service exists
            if (!class_exists(\App\Services\MonitoringCacheService::class)) {
                return ['status' => false, 'error' => 'MonitoringCacheService not found'];
            }

            // Test cache
            $testKey = 'validation_test_' . time();
            Cache::put($testKey, 'test', 5);
            $retrieved = Cache::get($testKey);
            Cache::forget($testKey);

            if ($retrieved !== 'test') {
                return ['status' => false, 'error' => 'Cache not working properly'];
            }

            return [
                'status' => true,
                'details' => 'Cache driver: ' . config('cache.default')
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    private function validateAnalytics(): array
    {
        try {
            // Check if analytics service exists
            if (!class_exists(\App\Services\AdvancedAnalyticsService::class)) {
                return ['status' => false, 'error' => 'AdvancedAnalyticsService not found'];
            }

            // Check if analytics controller exists
            if (!class_exists(\App\Http\Controllers\Api\AnalyticsController::class)) {
                return ['status' => false, 'error' => 'AnalyticsController not found'];
            }

            return [
                'status' => true,
                'details' => 'Analytics services available'
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    private function validateRoutes(): array
    {
        try {
            $routes = [
                '/api/health',
                '/api/health/ping',
                '/api/health/stats',
                '/api/analytics/dashboard',
                '/api/analytics/peak-hours',
                '/api/analytics/trend-prediction',
                '/api/analytics/kpi',
            ];

            $routeCollection = app('router')->getRoutes();
            $missing = [];

            foreach ($routes as $route) {
                $found = false;
                foreach ($routeCollection as $r) {
                    if ($r->uri() === trim($route, '/')) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $missing[] = $route;
                }
            }

            if (!empty($missing)) {
                return [
                    'status' => false,
                    'error' => 'Missing routes: ' . implode(', ', $missing)
                ];
            }

            return [
                'status' => true,
                'details' => count($routes) . ' routes registered'
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    private function validateSchedule(): array
    {
        try {
            $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
            $events = $schedule->events();
            
            $requiredTasks = [
                'backup:database',
                'faq-clustering',
                'wa-session-health-check',
                'refresh-chat-daily-stats',
            ];

            $found = [];
            foreach ($events as $event) {
                $command = $event->command ?? $event->description ?? '';
                foreach ($requiredTasks as $task) {
                    if (str_contains($command, $task)) {
                        $found[] = $task;
                    }
                }
            }

            $missing = array_diff($requiredTasks, $found);

            if (!empty($missing)) {
                return [
                    'status' => false,
                    'error' => 'Missing scheduled tasks: ' . implode(', ', $missing)
                ];
            }

            return [
                'status' => true,
                'details' => count($found) . ' scheduled tasks configured'
            ];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }
}
