<?php

use App\Jobs\RunAllFaqClusteringJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Schedule tasks
Schedule::command('chats:enrich', ['--batch' => 100])->everyFiveMinutes()->withoutOverlapping();

// Skill system: batch process learning setiap jam
Schedule::command('skills:batch-process', ['--limit' => 100])->hourly()->withoutOverlapping()->environments(['production']);

// ── AI Lifecycle Heartbeats ──
// Jantung AI — berdetak terus menerus di berbagai interval
Schedule::command('ai:heartbeat --mode=minute')->everyMinute()->withoutOverlapping()->appendOutputTo(storage_path('logs/ai-heartbeat.log'));
Schedule::command('ai:heartbeat --mode=hour')->hourly()->withoutOverlapping()->appendOutputTo(storage_path('logs/ai-heartbeat.log'));
Schedule::command('ai:heartbeat --mode=day')->dailyAt('03:00')->withoutOverlapping()->appendOutputTo(storage_path('logs/ai-heartbeat.log'));
Schedule::command('ai:heartbeat --mode=week')->weeklyOn(1, '04:00')->withoutOverlapping()->appendOutputTo(storage_path('logs/ai-heartbeat.log'));
Schedule::command('ai:heartbeat --mode=month')->monthlyOn(1, '05:00')->withoutOverlapping()->appendOutputTo(storage_path('logs/ai-heartbeat.log'));

// ── FAQ Clustering Otomatis (pakai job yang sudah ada) ──
Schedule::job(new RunAllFaqClusteringJob)->dailyAt('02:00')->withoutOverlapping();

// ── Retensi Data Chat (UU PDP) ──
Schedule::command('chats:prune')->dailyAt('03:30')->withoutOverlapping();

// ── H4 — Pemantauan kesehatan & notifikasi ──
Schedule::command('monitor:health')->everyFiveMinutes()->withoutOverlapping();

// ── H5 — Backup database harian terenkripsi ──
Schedule::command('backup:database')->dailyAt('01:30')->withoutOverlapping();

// ── F6 — Ringkasan percakapan otomatis ──
Schedule::command('chats:summarize --stale-minutes=30')->hourly()->withoutOverlapping();

Artisan::command('exports:prune', function () {
    $disk = Storage::disk('local');
    foreach ($disk->files('exports') as $file) {
        if ($disk->lastModified($file) < now()->subHours(2)->timestamp) {
            $disk->delete($file);
        }
    }
    $this->info('Ekspor sementara kedaluwarsa dibersihkan.');
});
Schedule::command('exports:prune')->hourly()->withoutOverlapping();
