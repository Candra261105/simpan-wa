<?php

use App\Http\Controllers\AIChatController;
use App\Http\Controllers\AiChatsController;
use App\Http\Controllers\AiLifecycleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\MessageTagController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProtectedMediaController;
use Illuminate\Support\Facades\Route;

Route::get('/storage/{path}', ProtectedMediaController::class)
    ->where('path', '.*')->middleware(['auth', 'active'])->name('media.protected');

Route::view('/knowledge', 'knowledge.index')->middleware([
    'auth', 'active', 'role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota',
])->name('knowledge');

/*
|--------------------------------------------------------------------------
| Guest Routes
|--------------------------------------------------------------------------
*/

Route::get('/login', [
    LoginController::class,
    'showLogin',
])->name('login');

// POST /login tanpa middleware guest — agar user bisa login ulang
// tanpa terblokir oleh guest middleware yang redirect ke dashboard
Route::post('/login', [
    LoginController::class,
    'login',
])->middleware('throttle:login')->name('login.post');

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'active'])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Logout
    |--------------------------------------------------------------------------
    */

    Route::post('/logout', [
        LoginController::class,
        'logout',
    ])->name('logout');

    /*
    |--------------------------------------------------------------------------
    | Root Redirect
    |--------------------------------------------------------------------------
    */

    Route::get('/', function () {
        return redirect()->route('dashboard');
    });

    /*
    |--------------------------------------------------------------------------
    | Dashboard — semua role
    |--------------------------------------------------------------------------
    */

    Route::get('/dashboard', [
        PageController::class,
        'dashboard',
    ])->name('dashboard');

    /*
    |--------------------------------------------------------------------------
    | Chat / Dokumentasi — semua role (data di-scope per wilayah)
    |--------------------------------------------------------------------------
    */

    Route::get('/chat', [
        PageController::class,
        'chat',
    ])->name('chat');

    Route::get('/chat/{id}', [
        PageController::class,
        'chatShow',
    ])->name('chat.show');

    Route::get('/laporan', [
        PageController::class,
        'laporan',
    ])->name('laporan');

    /*
    |--------------------------------------------------------------------------
    | Bot Chat AI — semua role
    |--------------------------------------------------------------------------
    */

    Route::get('/bot-chat', [
        PageController::class,
        'botChat',
    ])->name('bot-chat');

    /*
    |--------------------------------------------------------------------------
    | AI CHAT API — semua role
    |--------------------------------------------------------------------------
    */

    Route::prefix('ai')->name('ai.')->group(function () {
        Route::get('/sessions', [AIChatController::class, 'sessions'])->name('sessions');
        Route::post('/sessions', [AIChatController::class, 'createSession'])->name('sessions.create');
        Route::patch('/sessions/{id}', [AIChatController::class, 'renameSession'])->name('sessions.rename');
        Route::delete('/sessions/{id}', [AIChatController::class, 'deleteSession'])->name('sessions.delete');
        Route::get('/history/{session}', [AIChatController::class, 'history'])->name('history');
        Route::post('/chat', [AIChatController::class, 'chat'])->name('chat')->middleware('throttle:20,1');
    });

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Hak Akses (RBAC matrix) — semua role kecuali petugas
    |--------------------------------------------------------------------------
    */

    Route::get('/data-explorer', function () {
        return view('data-explorer.index');
    })->name('data-explorer');

    /*
    |--------------------------------------------------------------------------
    | AI Chats (manual CRUD) — untuk view lama yang masih pakai /ai-chats/*
    |--------------------------------------------------------------------------
    */
    Route::prefix('ai-chats')->name('ai-chats.')->group(function () {
        Route::get('/', [AiChatsController::class, 'index'])->name('index');
        Route::get('/tambah', [AiChatsController::class, 'tambah'])->name('tambah');
        Route::post('/store', [AiChatsController::class, 'store'])->name('store');
        Route::get('/edit/{id}', [AiChatsController::class, 'edit'])->name('edit');
        Route::post('/update/{id}', [AiChatsController::class, 'update'])->name('update');
        Route::get('/hapus/{id}', [AiChatsController::class, 'hapus'])->name('hapus');
    });

    /*
    |--------------------------------------------------------------------------
    | AI Settings — Admin + Koordinator
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/ai-settings', [
            PageController::class,
            'aiSettings',
        ])->name('ai-settings');

        Route::get('/settings/templates', [
            PageController::class,
            'templates',
        ])->name('settings.templates');
    });

    /*
    |--------------------------------------------------------------------------
    | Respon Otomatis — dihapus (fitur tidak digunakan lagi)
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin_provinsi,admin_kabkota,petugas')->group(function () {
        Route::redirect('/faq', '/analisis?tab=berulang')->name('faq');

        Route::get('/tts', [
            PageController::class,
            'tts',
        ])->name('tts');

        Route::get('/message-tags', [MessageTagController::class, 'index'])->name('message-tags');
    });

    /*
    |--------------------------------------------------------------------------
    | WhatsApp — semua role (koneksi/reset hanya Admin, lihat status semua)
    |--------------------------------------------------------------------------
    */

    Route::get('/whatsapp', [
        PageController::class,
        'whatsapp',
    ])->name('whatsapp');

    /*
    |--------------------------------------------------------------------------
    | Analisis Lanjutan — Admin + Koordinator
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/analisis', [
            PageController::class,
            'analisis',
        ])->name('analisis');
    });

    /*
    |--------------------------------------------------------------------------
    | Monitoring — Admin + Koordinator
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin_provinsi,koordinator_provinsi,admin_kabkota,koordinator_kabkota')->group(function () {
        Route::get('/monitoring', [
            PageController::class,
            'monitoring',
        ])->name('monitoring');

        Route::get('/monitoring/pengawasan', [
            PageController::class,
            'pengawasan',
        ])->name('monitoring.pengawasan');

        Route::get('/health', function () {
            return view('health.index');
        })->name('health');
    });

    /*
    |--------------------------------------------------------------------------
    | Manajemen User — Admin saja
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:admin_provinsi,admin_kabkota')->group(function () {
        Route::get('/users', [
            PageController::class,
            'users',
        ])->name('users');
    });

    /*
    |--------------------------------------------------------------------------
    | AI Lifecycle — Monitoring AI yang hidup dan terus belajar
    |--------------------------------------------------------------------------
    */

    Route::get('/ai-life', [
        AiLifecycleController::class,
        'index',
    ])->name('ai-life');
});
