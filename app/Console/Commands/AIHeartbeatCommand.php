<?php

namespace App\Console\Commands;

use App\Services\Skills\Lifecycle\AILifecycleManager;
use Illuminate\Console\Command;

class AIHeartbeatCommand extends Command
{
    protected $signature = 'ai:heartbeat
        {--mode=all : Mode heartbeat: all|minute|hour|day|week|month}';

    protected $description = 'AI Lifecycle Heartbeat -- membuat AI terus belajar dan hidup';

    public function handle(AILifecycleManager $lifecycle): int
    {
        $mode = $this->option('mode');
        $this->info("=== AI Heartbeat [{$mode}] ===");
        $this->newLine();

        match ($mode) {
            'minute' => $this->runMinute($lifecycle),
            'hour' => $this->runHour($lifecycle),
            'day' => $this->runDay($lifecycle),
            'week' => $this->runWeek($lifecycle),
            'month' => $this->runMonth($lifecycle),
            default => $this->runAll($lifecycle),
        };

        $stats = $lifecycle->getVitalStats();
        $heartbeat = $stats['last_heartbeat'] ?? [];
        $ago = $heartbeat['ago'] ?? 'N/A';
        $isAlive = $heartbeat['is_alive'] ?? false;
        $this->newLine();
        $this->line("Heartbeat: {$ago}");
        $this->line("AI Status: " . ($isAlive ? 'HIDUP' : 'TIDAK AKTIF'));

        return Command::SUCCESS;
    }

    private function runAll(AILifecycleManager $lifecycle): void
    {
        $report = $lifecycle->heartbeat();
        foreach ($report['actions'] as $action) {
            if (is_string($action)) {
                $this->line('- ' . $action);
            } elseif (is_array($action)) {
                $a = $action['action'] ?? 'unknown';
                $this->line('- ' . $a . ': ' . json_encode($action));
            }
        }
    }

    private function runMinute(AILifecycleManager $lifecycle): void
    {
        $result = $lifecycle->tickMinute();
        $created = $result['created'] ?? 0;
        $skipped = $result['skipped'] ?? 0;
        $this->line("Minute synthesis: {$created} created, {$skipped} skipped");
    }

    private function runHour(AILifecycleManager $lifecycle): void
    {
        $result = $lifecycle->tickHour();
        $fromFeedback = $result['from_feedback'] ?? [];
        $fromContext = $result['from_context'] ?? [];
        $fbCreated = $fromFeedback['created'] ?? 0;
        $ctxCreated = $fromContext['created'] ?? 0;
        $this->line('Hourly synthesis:');
        $this->line("  From feedback: {$fbCreated} created");
        $this->line("  From context: {$ctxCreated} created");
    }

    private function runDay(AILifecycleManager $lifecycle): void
    {
        $result = $lifecycle->tickDay();
        $tuning = $result['tuning'] ?? [];
        $adjustments = $tuning['adjustments'] ?? [];
        $this->line('Daily tuning:');
        foreach ($adjustments as $adj) {
            $this->line('  - ' . $adj);
        }
        $cleaned = $result['orphaned_contexts_cleaned'] ?? 0;
        $this->line("  Cleaned: {$cleaned} orphaned contexts");
    }

    private function runWeek(AILifecycleManager $lifecycle): void
    {
        $result = $lifecycle->tickWeek();
        $gapsFound = $result['gaps_found'] ?? 0;
        $this->line("Weekly gap analysis:");
        $this->line("  Gaps found: {$gapsFound}");
        $gaps = $result['gaps'] ?? [];
        foreach ($gaps as $gap) {
            $type = $gap['type'] ?? 'unknown';
            $desc = $gap['question'] ?? $gap['skill'] ?? '(none)';
            $this->line("  - [{$type}] {$desc}");
        }
    }

    private function runMonth(AILifecycleManager $lifecycle): void
    {
        $result = $lifecycle->tickMonth();
        $synth = $result['synthesis'] ?? [];
        $synthCreated = $synth['created'] ?? 0;
        $histCount = $result['tuning_history_count'] ?? 0;
        $this->line('Monthly comprehensive:');
        $this->line("  Synthesis: {$synthCreated} created");
        $this->line("  Tuning history: {$histCount} entries");
    }
}
