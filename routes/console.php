<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
Schedule::job(new \App\Jobs\RunAllFaqClusteringJob())->dailyAt('02:00')->withoutOverlapping();

// ── Retensi Data Chat (UU PDP) ──
Schedule::command('chats:prune')->dailyAt('03:30')->withoutOverlapping();

