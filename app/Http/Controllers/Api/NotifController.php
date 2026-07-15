<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Notifikasi berbasis polling — menggantikan SSE yang membebani server.
 * Frontend memanggil endpoint ini setiap 10 detik (configurable).
 * Sangat ringan: hanya baca cache, tidak ada query DB.
 */
class NotifController extends Controller
{
    public function poll(): JsonResponse
    {
        $userId = Auth::id();

        $chat     = Cache::pull("new_chat_{$userId}");
        $handover = Cache::pull("handover_notif_{$userId}");
        $voice    = Cache::pull("voice_msg_{$userId}");

        return response()->json([
            'chat'     => $chat,
            'handover' => $handover,
            'voice'    => $voice,
            'ts'       => now()->timestamp,
        ]);
    }
}
