<?php

use App\Http\Controllers\Api\AnalisisController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ChatDocumentationController;
use App\Http\Controllers\Api\FaqController;
use App\Http\Controllers\Api\ClaudeController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\MonitoringController;
use App\Http\Controllers\Api\NotifController;
use App\Http\Controllers\Api\OllamaController;
use App\Http\Controllers\Api\TtsController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Controllers\Api\AIController;
use App\Http\Controllers\Api\SmartApiKeyController;
use App\Http\Controllers\Api\SystemController;
use Illuminate\Support\Facades\Route;

// ── Public: Health Check & Monitoring ──────────────────────────────────────────
Route::get('/health', [App\Http\Controllers\Api\HealthController::class, 'index'])->name('health.index');
Route::get('/health/ping', [App\Http\Controllers\Api\HealthController::class, 'ping'])->name('health.ping');
Route::get('/health/stats', [App\Http\Controllers\Api\HealthController::class, 'stats'])->name('health.stats');

// ── Public: WA sidecar webhook ─────────────────────────────────────────────────
Route::post('/wa/incoming', [ChatController::class, 'incoming'])->name('wa.incoming');
Route::post('/wa/log-audit', [ChatController::class, 'logAudit'])->name('wa.log-audit');
Route::post('/wa/heartbeat', [WhatsAppController::class, 'heartbeat'])->name('wa.heartbeat');

// ── Authenticated API ──────────────────────────────────────────────────────────
Route::middleware(['auth', 'active'])->group(function () {

    // Notifikasi polling — semua role
    Route::get('/notif/poll', [NotifController::class, 'poll']);
    Route::get('/system/queue-status', [SystemController::class, 'queueStatus']);
    Route::post('/system/refresh-daily-stats', [SystemController::class, 'refreshDailyStats']);

    // ── AI Operation Tracking — semua role ─────────────────────────────────────
    Route::get('/ai/operations', [\App\Http\Controllers\Api\SystemController::class, 'aiOperations']);
    Route::get('/ai/operations/{id}', [\App\Http\Controllers\Api\SystemController::class, 'operationStatus']);

    // ── Dashboard — semua role ─────────────────────────────────────────────────
    Route::get('/dashboard/stats',       [DashboardController::class, 'stats']);
    Route::get('/dashboard/chart',       [DashboardController::class, 'chartData']);
    Route::post('/dashboard/ai-analysis',[DashboardController::class, 'generateAiAnalysis'])->middleware('throttle:10,1');
    Route::get('/dashboard/ai-operation/{id}', [DashboardController::class, 'operationStatus']);

    // ── Chats — semua role (data di-scope per wilayah di controller) ──────────
    Route::get('/chats',                            [ChatController::class, 'index']);
    Route::get('/chats/documentation/list',         [ChatDocumentationController::class, 'conversations']);
    Route::get('/chats/documentation/thread/{contactNumber}', [ChatDocumentationController::class, 'thread']);
    Route::get('/chats/documentation/export-text/{contactNumber}', [ChatDocumentationController::class, 'exportText']);
    Route::get('/chats/documentation/pdf/{contactNumber}', [ChatDocumentationController::class, 'exportPdf']);
    Route::post('/chats/documentation/screenshot',  [ChatDocumentationController::class, 'saveScreenshot']);
    Route::post('/chats/documentation/reply',       [ChatDocumentationController::class, 'reply']);
    Route::get('/chats/documentation/suggestion/{id}', [ChatDocumentationController::class, 'getAiSuggestion']);
    Route::get('/chats/{id}',                       [ChatController::class, 'show']);
    Route::post('/chats/reply',                     [ChatController::class, 'reply']);
    Route::post('/chats/reply-voice',               [ChatController::class, 'replyVoice']);
    Route::post('/chats/auto-match-qa',             [ChatController::class, 'autoMatchQA']); // AI auto-match Q&A
    Route::delete('/chats/{id}',                    [ChatController::class, 'destroy']);
    Route::post('/chats/bulk-delete',               [ChatController::class, 'bulkDelete']);


    // ── FAQ / Pertanyaan berulang — semua role ────────────────────────────────
    Route::get('/faq',               [FaqController::class, 'index']);
    Route::get('/faq/export',        [FaqController::class, 'exportFaq']);
    Route::get('/faq/pdf',           [FaqController::class, 'downloadPdf']);
    Route::get('/faq/{id}/variations',[FaqController::class, 'variations']);
    Route::delete('/faq/{id}',       [FaqController::class, 'destroy']);
    Route::put('/faq/{id}',          [FaqController::class, 'update']);
    Route::delete('/faq/cluster/{id}', [FaqController::class, 'destroyCluster']);
    Route::put('/faq/cluster/{id}/samples', [FaqController::class, 'updateClusterSamples']);

    // ── WhatsApp — status/QR semua role, connect/reset/logout Admin saja ──────
    Route::get('/whatsapp/status', [WhatsAppController::class, 'status']);
    Route::get('/whatsapp/qr',     [WhatsAppController::class, 'qr']);

    Route::middleware('role:admin_provinsi,admin_kabkota')->group(function () {
        Route::post('/whatsapp/connect',    [WhatsAppController::class, 'connect']);
        Route::post('/whatsapp/reset',      [WhatsAppController::class, 'reset']);
        Route::post('/whatsapp/disconnect', [WhatsAppController::class, 'disconnect']);
        Route::post('/whatsapp/logout',     [WhatsAppController::class, 'logout']);
    });

    Route::post('/whatsapp/send', [WhatsAppController::class, 'sendMessage']);

    // ── Ollama AI — semua role ─────────────────────────────────────────────────
    Route::post('/ollama/chat',    [OllamaController::class, 'chat']);
    Route::post('/ollama/stream',  [OllamaController::class, 'stream']);
    Route::get('/ollama/status',   [OllamaController::class, 'status']);
    Route::get('/ollama/db-context',[OllamaController::class, 'dbContext']);

    // ── Claude AI — semua role ─────────────────────────────────────────────────
    Route::post('/claude/chat',  [ClaudeController::class, 'chat']);
    Route::get('/claude/status', [ClaudeController::class, 'status']);

    // ── Multi AI Provider — semua role ─────────────────────────────────────────
    Route::get('/ai/status',  [AIController::class, 'status']);
    Route::get('/ai/config',  [AIController::class, 'config']);
    Route::get('/ai/models/{provider}', [AIController::class, 'models']);

    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::put('/ai/config', [AIController::class, 'updateConfig']);
        Route::get('/ai/smart-api-key', [SmartApiKeyController::class, 'index']);
        Route::post('/ai/smart-api-key', [SmartApiKeyController::class, 'detectAndSave']);
        Route::put('/ai/smart-api-key/{id}', [SmartApiKeyController::class, 'update']);
        Route::post('/ai/manual-provider', [SmartApiKeyController::class, 'saveManual']);
        Route::put('/ai/smart-api-key/{id}/toggle-active', [SmartApiKeyController::class, 'toggleActive']);
        Route::delete('/ai/smart-api-key/{id}', [SmartApiKeyController::class, 'destroy']);
    });

    // ── Laporan — semua role (data di-scope per wilayah) ──────────────────────
    Route::get('/laporan/data', [LaporanController::class, 'getData']);
    Route::get('/laporan/rows', [LaporanController::class, 'listRows']);
    Route::get('/laporan/pdf',  [LaporanController::class, 'downloadPdf']);

    // ── TTS — Admin + Petugas saja ─────────────────────────────────────────────
    Route::middleware('role:admin_provinsi,admin_kabkota,petugas')->group(function () {
        Route::get('/tts/pending-audios', [TtsController::class, 'pendingAudios']);
        Route::get('/tts/chats/{id}',     [TtsController::class, 'showAudioChat']);
        Route::post('/tts/reply',          [TtsController::class, 'reply']);
        Route::post('/tts/convert',        [TtsController::class, 'convertToAudio']);
    });

    // ── Monitoring — Admin + Koordinator saja ─────────────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/monitoring',     [MonitoringController::class, 'index']);
        Route::get('/monitoring/pdf', [MonitoringController::class, 'downloadPdf']);
        Route::get('/monitoring/response-time', [MonitoringController::class, 'responseTimeDetail']);
    });

    // ── Analisis — Admin + Koordinator saja ───────────────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/analisis/sentiment',          [AnalisisController::class, 'sentiment']);
        Route::get('/analisis/repeated-questions', [FaqController::class, 'index']); // Legacy, keep if still used
        Route::get('/analisis/faq',                [AnalisisController::class, 'faqAnalysis']);
        Route::post('/analisis/faq/cluster',       [AnalisisController::class, 'runFaqClustering'])->middleware('throttle:10,1');
        Route::get('/analisis/handover-logs',      [AnalisisController::class, 'handoverLogs']);
    });

    // ── Advanced Analytics — Admin + Koordinator saja ─────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/analytics/dashboard',         [\App\Http\Controllers\Api\AnalyticsController::class, 'dashboard']);
        Route::get('/analytics/peak-hours',        [\App\Http\Controllers\Api\AnalyticsController::class, 'peakHours']);
        Route::get('/analytics/trend-prediction',  [\App\Http\Controllers\Api\AnalyticsController::class, 'trendPrediction']);
        Route::get('/analytics/cross-wilayah',     [\App\Http\Controllers\Api\AnalyticsController::class, 'crossWilayahCorrelation']);
        Route::get('/analytics/kpi',               [\App\Http\Controllers\Api\AnalyticsController::class, 'kpiTracking']);
        Route::post('/analytics/refresh-cache',    [\App\Http\Controllers\Api\AnalyticsController::class, 'refreshCache']);
    });


    // ── Users (admin only) — CRUD + Activity + Login logs ────────────────────
    Route::middleware('role:admin_provinsi,admin_kabkota')->group(function () {
        Route::get('/users/meta',        [UserController::class, 'meta']);
        Route::get('/users',             [UserController::class, 'index']);
        Route::post('/users',            [UserController::class, 'store']);
        Route::put('/users/{id}',        [UserController::class, 'update']);
        Route::delete('/users/{id}',     [UserController::class, 'destroy']);
        Route::put('/users/{id}/status', [UserController::class, 'toggleStatus']);
        Route::get('/users/{id}/activity',[UserController::class, 'activity']);
        Route::get('/users/activity-logs',[UserController::class, 'activityLogs']);
        Route::get('/users/login-logs',   [UserController::class, 'loginLogs']);
    });


    // ── Data Explorer (AI-Enriched Data) ───────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->prefix('data-explorer')->group(function () {
        Route::get('/search',      [\App\Http\Controllers\Api\DataExplorerController::class, 'search']);
        Route::get('/stats',       [\App\Http\Controllers\Api\DataExplorerController::class, 'stats']);
        Route::get('/tags',        [\App\Http\Controllers\Api\DataExplorerController::class, 'tags']);
        Route::get('/intents',     [\App\Http\Controllers\Api\DataExplorerController::class, 'intentCategories']);
        Route::get('/export',      [\App\Http\Controllers\Api\DataExplorerController::class, 'export']);
        Route::post('/enrich',     [\App\Http\Controllers\Api\DataExplorerController::class, 'enrich']);
        Route::post('/enrich-batch', [\App\Http\Controllers\Api\DataExplorerController::class, 'enrichBatch']);
        Route::get('/knowledge',   [\App\Http\Controllers\Api\DataExplorerController::class, 'knowledgeSearch']);
        Route::get('/knowledge/stats', [\App\Http\Controllers\Api\DataExplorerController::class, 'knowledgeStats']);
        Route::get('/pdf',              [\App\Http\Controllers\Api\DataExplorerController::class, 'downloadPdf']);
        Route::get('/search/pdf',       [\App\Http\Controllers\Api\DataExplorerController::class, 'downloadSearchPdf']);
        Route::get('/search/excel',     [\App\Http\Controllers\Api\DataExplorerController::class, 'downloadSearchExcel']);
        Route::put('/chat/{id}',        [\App\Http\Controllers\Api\DataExplorerController::class, 'updateChat']);
    });
});
