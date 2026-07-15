<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class DevServerCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dev:start 
                            {--host=127.0.0.1 : The host to serve on}
                            {--port=8000 : The port to serve on}
                            {--no-scheduler : Disable automatic scheduler}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Start development server with automatic scheduler';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $host = $this->option('host');
        $port = $this->option('port');
        $noScheduler = $this->option('no-scheduler');

        $this->info('🚀 Starting CORTEX-PST Development Server...');
        $this->newLine();

        // Show banner
        $this->line('╔═══════════════════════════════════════════════════════════╗');
        $this->line('║           CORTEX-PST Development Server v2.0             ║');
        $this->line('╚═══════════════════════════════════════════════════════════╝');
        $this->newLine();

        $this->info("📡 Server: http://{$host}:{$port}");
        $this->info("🎨 Vite: npm run start (run in separate terminal)");
        
        if (!$noScheduler) {
            $this->info("⏰ Scheduler: Running automatically in background");
            $this->newLine();
            $this->comment('📋 Scheduled Tasks:');
            $this->line('   • FAQ Clustering - Every hour');
            $this->line('   • WA Session Health - Every minute');
            $this->line('   • Chat Stats - Every 15 minutes');
            $this->line('   • Daily Backup - 02:00 AM (keep 7 days)');
            $this->line('   • Weekly Backup - Sunday 03:00 AM (keep 30 days)');
        } else {
            $this->warn("⏰ Scheduler: Disabled");
        }

        $this->newLine();
        $this->comment('💡 Tips:');
        $this->line('   • Health Check: http://' . $host . ':' . $port . '/health');
        $this->line('   • Run npm start in another terminal for Vite + Auto Scheduler');
        $this->line('   • Press Ctrl+C to stop');
        $this->newLine();

        $processes = [];

        // Start Laravel server
        $serverProcess = new Process([
            PHP_BINARY,
            'artisan',
            'serve',
            "--host={$host}",
            "--port={$port}"
        ], base_path());
        
        $serverProcess->setTimeout(null);
        $serverProcess->start();
        $processes[] = $serverProcess;

        // Start scheduler if not disabled
        $schedulerProcess = null;
        if (!$noScheduler) {
            $schedulerProcess = new Process([
                'node',
                'start-scheduler.js'
            ], base_path());
            
            $schedulerProcess->setTimeout(null);
            $schedulerProcess->start();
            $processes[] = $schedulerProcess;

            // Give scheduler a moment to start
            sleep(1);
        }

        $this->info('✓ All services started!');
        $this->newLine();

        // Handle output and keep processes running
        try {
            while (true) {
                // Check Laravel server
                if (!$serverProcess->isRunning()) {
                    $this->error('Laravel server stopped unexpectedly!');
                    break;
                }

                // Output from Laravel server
                $serverOutput = $serverProcess->getIncrementalOutput();
                if ($serverOutput) {
                    $this->line($serverOutput);
                }

                // Check scheduler
                if ($schedulerProcess && !$schedulerProcess->isRunning()) {
                    $this->warn('Scheduler stopped. Restarting...');
                    $schedulerProcess = new Process([
                        'node',
                        'start-scheduler.js'
                    ], base_path());
                    $schedulerProcess->setTimeout(null);
                    $schedulerProcess->start();
                }

                // Output from scheduler
                if ($schedulerProcess) {
                    $schedulerOutput = $schedulerProcess->getIncrementalOutput();
                    if ($schedulerOutput) {
                        $this->comment($schedulerOutput);
                    }
                }

                usleep(100000); // 100ms sleep
            }
        } catch (\Exception $e) {
            $this->error('Error: ' . $e->getMessage());
        } finally {
            // Cleanup
            $this->info("\n🛑 Shutting down...");
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            $this->info('✓ All services stopped');
        }

        return 0;
    }
}
