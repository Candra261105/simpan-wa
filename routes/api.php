<?php

use App\Http\Controllers\Api\AIController;
use App\Http\Controllers\Api\AILifecycleController;
use App\Http\Controllers\Api\AnalisisController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ChatDocumentationController;
use App\Http\Controllers\Api\ChatExportController;
use App\Http\Controllers\Api\ChatWorkflowController;
use App\Http\Controllers\Api\ClaudeController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DataExplorerController;
use App\Http\Controllers\Api\FaqController;
use App\Http\Controllers\Api\FaqVersionController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LaporanController;
use App\Http\Controllers\Api\MonitoringController;
use App\Http\Controllers\Api\NotifController;
use App\Http\Controllers\Api\OllamaController;
use App\Http\Controllers\Api\PengawasanController;
use App\Http\Controllers\Api\SmartApiKeyController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\TemplateController;
use App\Http\Controllers\Api\TtsController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WhatsAppController;
use App\Http\Middleware\VerifyWaSecret;
use App\Models\ProviderApiKey;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;

// ── Public: Health Check & Monitoring ──────────────────────────────────────────
Route::get('/health', [HealthController::class, 'index'])->name('health.index');
Route::get('/health/ping', [HealthController::class, 'ping'])->name('health.ping');
Route::get('/health/stats', [HealthController::class, 'stats'])
    ->middleware(['auth', 'active', 'role:admin_provinsi'])->name('health.stats');

// ── Public: WA sidecar webhook ─────────────────────────────────────────────────
Route::post('/wa/incoming', [ChatController::class, 'incoming'])->middleware(['wa.secret', 'throttle:30,1'])->name('wa.incoming');
Route::post('/wa/log-audit', [ChatController::class, 'logAudit'])->middleware(['wa.secret', 'throttle:60,1'])->name('wa.log-audit');
Route::post('/wa/heartbeat', [WhatsAppController::class, 'heartbeat'])->middleware(['wa.secret', 'throttle:20,1'])->name('wa.heartbeat');
Route::post('/wa/session-event', [WhatsAppController::class, 'sessionEvent'])->middleware(['wa.secret', 'throttle:60,1'])->name('wa.session-event');

// ── Public: Endpoint untuk sidecar mengambil API key transkripsi ──────────────
Route::get('/transcription-key', function () {
    if (! VerifyWaSecret::isValid((string) request()->header('X-WA-Secret'))) {
        return response()->json(['error' => 'Tidak terautentikasi'], 401);
    }

    $provider = config('services.transcription.provider', 'groq');
    $key = '';

    // Coba dari config .env dulu
    if ($provider === 'groq') {
        $key = trim((string) config('services.transcription.groq.key', ''));
        if (! $key) {
            $key = trim((string) config('ai.groq.api_key', ''));
        }
    } elseif ($provider === 'openai') {
        $key = trim((string) config('services.transcription.openai.key', ''));
    }

    // Fallback ke database
    if (! $key) {
        try {
            $dbKey = ProviderApiKey::where('provider', $provider)
                ->where('is_active', true)
                ->where('status', 'valid')
                ->orderBy('priority')
                ->first();
            if ($dbKey) {
                try {
                    $decrypted = $dbKey->encrypted_key
                        ? Crypt::decryptString($dbKey->encrypted_key)
                        : ($dbKey->api_key_encrypted
                            ? Crypt::decryptString($dbKey->api_key_encrypted)
                            : null);
                    if ($decrypted) {
                        $key = $decrypted;
                    }
                } catch (Throwable $e) {
                    // Fallback .env lagi jika decrypt gagal
                    if ($provider === 'groq') {
                        $key = trim((string) config('ai.groq.api_key', ''));
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('Transcription-key endpoint: DB error', ['error' => $e->getMessage()]);
        }
    }

    return response()->json([
        'key' => $key,
        'provider' => $provider,
        'source' => $key ? 'configured' : 'empty',
    ]);
})->middleware(['wa.secret', 'throttle:60,1'])->name('transcription-key');

// ── Authenticated API ──────────────────────────────────────────────────────────
Route::middleware(['auth', 'active', 'throttle:api'])->group(function () {

    // Notifikasi polling — semua role
    Route::get('/notif/poll', [NotifController::class, 'poll']);
    Route::get('/system/queue-status', [SystemController::class, 'queueStatus']);
    Route::post('/system/refresh-daily-stats', [SystemController::class, 'refreshDailyStats']);

    // ── AI Operation Tracking — semua role ─────────────────────────────────────
    Route::get('/ai/operations', [SystemController::class, 'aiOperations']);
    Route::get('/ai/operations/{id}', [SystemController::class, 'operationStatus']);

    // ── Dashboard — semua role ─────────────────────────────────────────────────
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/dashboard/chart', [DashboardController::class, 'chartData']);
    Route::post('/dashboard/ai-analysis', [DashboardController::class, 'generateAiAnalysis'])->middleware('throttle:10,1');
    Route::get('/dashboard/ai-operation/{id}', [DashboardController::class, 'operationStatus']);

    // ── Chats — semua role (data di-scope per wilayah di controller) ──────────
    Route::get('/chats', [ChatController::class, 'index']);
    Route::post('/chats/{id}/exports', [ChatExportController::class, 'store'])->middleware('throttle:5,1');
    Route::get('/chat-exports/{id}', [ChatExportController::class, 'show']);
    Route::get('/chat-exports/{id}/download', [ChatExportController::class, 'download']);
    Route::get('/chats/documentation/list', [ChatDocumentationController::class, 'conversations']);
    Route::get('/chats/documentation/thread/{contactNumber}', [ChatDocumentationController::class, 'thread']);
    Route::get('/chats/documentation/export-text/{contactNumber}', [ChatDocumentationController::class, 'exportText']);
    Route::get('/chats/documentation/pdf/{contactNumber}', [ChatDocumentationController::class, 'exportPdf']);
    Route::post('/chats/documentation/screenshot', [ChatDocumentationController::class, 'saveScreenshot'])->middleware('throttle:20,1');
    Route::post('/chats/documentation/reply', [ChatDocumentationController::class, 'reply'])->middleware('throttle:wa-send');
    Route::get('/chats/documentation/suggestion/{id}', [ChatDocumentationController::class, 'getAiSuggestion']);
    Route::get('/chats/{id}', [ChatController::class, 'show']);
    Route::post('/chats/reply', [ChatController::class, 'reply'])->middleware('throttle:wa-send');
    Route::post('/chats/reply-voice', [ChatController::class, 'replyVoice'])->middleware('throttle:20,1');
    Route::post('/chats/auto-match-qa', [ChatController::class, 'autoMatchQA']); // AI auto-match Q&A
    Route::delete('/chats/{id}', [ChatController::class, 'destroy']);
    Route::post('/chats/bulk-delete', [ChatController::class, 'bulkDelete'])->middleware('throttle:10,1');

    // ── Alur kerja inbox: assign, eskalasi, prioritas, catatan internal, ringkasan (G/F4/F5/F6) ──
    Route::post('/chats/{id}/assign', [ChatWorkflowController::class, 'assign']);
    Route::post('/chats/{id}/claim', [ChatWorkflowController::class, 'claim']);
    Route::post('/chats/{id}/escalate', [ChatWorkflowController::class, 'escalate']);
    Route::put('/chats/{id}/priority', [ChatWorkflowController::class, 'updatePriority']);
    Route::get('/chats/{id}/summary', [ChatWorkflowController::class, 'summary']);
    Route::get('/chats/{id}/notes', [ChatWorkflowController::class, 'notes']);
    Route::post('/chats/{id}/notes', [ChatWorkflowController::class, 'addNote']);
    Route::delete('/chats/notes/{noteId}', [ChatWorkflowController::class, 'deleteNote']);

    // ── FAQ / Pertanyaan berulang — semua role ────────────────────────────────
    Route::get('/faq', [FaqController::class, 'index']);
    Route::get('/faq/export', [FaqController::class, 'exportFaq']);
    Route::get('/faq/pdf', [FaqController::class, 'downloadPdf']);
    Route::get('/faq/{id}/variations', [FaqController::class, 'variations']);
    Route::delete('/faq/{id}', [FaqController::class, 'destroy']);
    Route::put('/faq/{id}', [FaqController::class, 'update']);
    Route::delete('/faq/cluster/{id}', [FaqController::class, 'destroyCluster']);
    Route::put('/faq/cluster/{id}/samples', [FaqController::class, 'updateClusterSamples']);

    // ── Versi FAQ / knowledge (D6): draft → review → published → archived ────
    Route::get('/faq-versions', [FaqVersionController::class, 'index']);
    Route::get('/faq-versions/{id}', [FaqVersionController::class, 'show']);
    Route::post('/faq-versions', [FaqVersionController::class, 'store']);
    Route::put('/faq-versions/{id}', [FaqVersionController::class, 'update']);
    Route::post('/faq-versions/{id}/submit-review', [FaqVersionController::class, 'submitReview']);
    Route::post('/faq-versions/{id}/publish', [FaqVersionController::class, 'publish']);
    Route::post('/faq-versions/{id}/archive', [FaqVersionController::class, 'archive']);

    // ── WhatsApp — status/QR semua role, connect/reset/logout Admin saja ──────
    Route::get('/whatsapp/status', [WhatsAppController::class, 'status']);
    Route::get('/whatsapp/qr', [WhatsAppController::class, 'qr']);

    Route::middleware('role:admin_provinsi,admin_kabkota')->group(function () {
        Route::post('/whatsapp/connect', [WhatsAppController::class, 'connect']);
        Route::post('/whatsapp/reset', [WhatsAppController::class, 'reset']);
        Route::post('/whatsapp/disconnect', [WhatsAppController::class, 'disconnect']);
        Route::post('/whatsapp/logout', [WhatsAppController::class, 'logout']);
    });

    Route::post('/whatsapp/send', [WhatsAppController::class, 'sendMessage'])->middleware('throttle:wa-send');

    // ── Ollama AI — semua role ─────────────────────────────────────────────────
    Route::post('/ollama/chat', [OllamaController::class, 'chat'])->middleware('throttle:30,1');
    Route::post('/ollama/stream', [OllamaController::class, 'stream']);
    Route::get('/ollama/status', [OllamaController::class, 'status']);
    Route::get('/ollama/db-context', [OllamaController::class, 'dbContext']);

    // ── Claude AI — semua role ─────────────────────────────────────────────────
    Route::post('/claude/chat', [ClaudeController::class, 'chat'])->middleware('throttle:30,1');
    Route::get('/claude/status', [ClaudeController::class, 'status']);

    // ── Multi AI Provider — semua role ─────────────────────────────────────────
    Route::get('/ai/status', [AIController::class, 'status']);
    Route::get('/ai/config', [AIController::class, 'config']);
    Route::get('/ai/models/{provider}', [AIController::class, 'models']);

    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::put('/ai/config', [AIController::class, 'updateConfig']);
        Route::get('/ai/smart-api-key', [SmartApiKeyController::class, 'index']);
        Route::post('/ai/smart-api-key', [SmartApiKeyController::class, 'detectAndSave'])->middleware('throttle:30,1');
        Route::put('/ai/smart-api-key/{id}', [SmartApiKeyController::class, 'update']);
        Route::post('/ai/manual-provider', [SmartApiKeyController::class, 'saveManual']);
        Route::put('/ai/smart-api-key/{id}/toggle-active', [SmartApiKeyController::class, 'toggleActive']);
        Route::delete('/ai/smart-api-key/{id}', [SmartApiKeyController::class, 'destroy']);
    });

    // ── Laporan — semua role (data di-scope per wilayah) ──────────────────────
    Route::get('/laporan/data', [LaporanController::class, 'getData']);
    Route::get('/laporan/rows', [LaporanController::class, 'listRows']);
    Route::get('/laporan/pdf', [LaporanController::class, 'downloadPdf']);

    // ── TTS — Admin + Petugas saja ─────────────────────────────────────────────
    Route::middleware('role:admin_provinsi,admin_kabkota,petugas')->group(function () {
        Route::get('/tts/pending-audios', [TtsController::class, 'pendingAudios']);
        Route::get('/tts/chats/{id}', [TtsController::class, 'showAudioChat']);
        Route::post('/tts/reply', [TtsController::class, 'reply']);
        Route::post('/tts/convert', [TtsController::class, 'convertToAudio']);
    });

    // ── Monitoring — Admin + Koordinator saja ─────────────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/monitoring', [MonitoringController::class, 'index']);
        Route::get('/monitoring/pdf', [MonitoringController::class, 'downloadPdf']);
        Route::get('/monitoring/response-time', [MonitoringController::class, 'responseTimeDetail']);
        Route::get('/monitoring/pengawasan', [PengawasanController::class, 'index']);
        Route::get('/monitoring/pengawasan/konsultasi-warning', [PengawasanController::class, 'konsultasiWarning']);
        Route::get('/monitoring/pengawasan/konsultasi-selesai', [PengawasanController::class, 'konsultasiSelesai']);
        Route::get('/monitoring/pengawasan/pdf', [PengawasanController::class, 'downloadPdf']);
        Route::get('/monitoring/pengawasan/csv', [PengawasanController::class, 'downloadCsv']);
        Route::get('/monitoring/pengawasan/excel', [PengawasanController::class, 'downloadExcel']);
    });

    // ── Templates (untuk dokumentasi chat) ─────────────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota,petugas')->group(function () {
        Route::get('/templates', [TemplateController::class, 'index']);
        Route::get('/templates/categories', [TemplateController::class, 'categories']);
        Route::post('/templates/{id}/render', [TemplateController::class, 'preview']);
        Route::get('/templates/{id}/usages', [TemplateController::class, 'usages']);
    });

    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::post('/templates', [TemplateController::class, 'store']);
        Route::get('/templates/{id}', [TemplateController::class, 'show']);
        Route::put('/templates/{id}', [TemplateController::class, 'update']);
        Route::delete('/templates/{id}', [TemplateController::class, 'destroy']);
    });

    // ── Analisis — Admin + Koordinator saja ───────────────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/analisis/sentiment', [AnalisisController::class, 'sentiment']);
        Route::get('/analisis/faq', [AnalisisController::class, 'faqAnalysis']);
        Route::post('/analisis/faq/cluster', [AnalisisController::class, 'runFaqClustering'])->middleware('throttle:10,1');
        Route::get('/analisis/handover-logs', [AnalisisController::class, 'handoverLogs']);
    });

    // ── Advanced Analytics — Admin + Koordinator saja ─────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/analytics/dashboard', [AnalyticsController::class, 'dashboard']);
        Route::get('/analytics/peak-hours', [AnalyticsController::class, 'peakHours']);
        Route::get('/analytics/trend-prediction', [AnalyticsController::class, 'trendPrediction']);
        Route::get('/analytics/cross-wilayah', [AnalyticsController::class, 'crossWilayahCorrelation']);
        Route::get('/analytics/kpi', [AnalyticsController::class, 'kpiTracking']);
        Route::post('/analytics/refresh-cache', [AnalyticsController::class, 'refreshCache']);
    });

    // ── Users (admin only) — CRUD + Activity + Login logs ────────────────────
    Route::middleware('role:admin_provinsi,admin_kabkota')->group(function () {
        Route::get('/users/meta', [UserController::class, 'meta']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::delete('/users/{id}', [UserController::class, 'destroy']);
        Route::put('/users/{id}/status', [UserController::class, 'toggleStatus']);
        Route::get('/users/{id}/activity', [UserController::class, 'activity']);
        Route::get('/users/activity-logs', [UserController::class, 'activityLogs']);
        Route::get('/users/login-logs', [UserController::class, 'loginLogs']);
    });

    // ── Data Explorer (AI-Enriched Data) ───────────────────────────
    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->prefix('data-explorer')->group(function () {
        Route::get('/search', [DataExplorerController::class, 'search']);
        Route::get('/stats', [DataExplorerController::class, 'stats']);
        Route::get('/tags', [DataExplorerController::class, 'tags']);
        Route::get('/intents', [DataExplorerController::class, 'intentCategories']);
        Route::get('/export', [DataExplorerController::class, 'export']);
        Route::post('/enrich', [DataExplorerController::class, 'enrich']);
        Route::post('/enrich-batch', [DataExplorerController::class, 'enrichBatch']);
        Route::get('/knowledge', [DataExplorerController::class, 'knowledgeSearch']);
        Route::get('/knowledge/stats', [DataExplorerController::class, 'knowledgeStats']);
        Route::get('/pdf', [DataExplorerController::class, 'downloadPdf']);
        Route::get('/search/pdf', [DataExplorerController::class, 'downloadSearchPdf']);
        Route::get('/search/excel', [DataExplorerController::class, 'downloadSearchExcel']);
        Route::put('/chat/{id}', [DataExplorerController::class, 'updateChat']);
    });

    // ── AI Lifecycle ─────────────────────────────────────────────────
    Route::middleware('auth:sanctum')->prefix('ai/lifecycle')->name('api.ai.lifecycle.')->group(function () {
        Route::get('/vital', [AILifecycleController::class, 'vital'])->name('vital');
        Route::get('/tuning', [AILifecycleController::class, 'tuning'])->name('tuning');
        Route::get('/gaps', [AILifecycleController::class, 'gaps'])->name('gaps');
        Route::post('/heartbeat', [AILifecycleController::class, 'heartbeat'])->middleware('throttle:20,1')->name('heartbeat');
        Route::post('/synthesize', [AILifecycleController::class, 'synthesize'])->middleware('throttle:20,1')->name('synthesize');
    });
});
