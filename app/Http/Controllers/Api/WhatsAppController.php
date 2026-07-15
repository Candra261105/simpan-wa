<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppSession;
use App\Services\WhatsAppService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Session WA per WILAYAH — semua user dalam satu wilayah
 * berbagi koneksi WhatsApp yang sama.
 */
class WhatsAppController extends Controller
{
    public function __construct(private readonly WhatsAppService $wa) {}

    public function status(): JsonResponse
    {
        $user    = Auth::user();
        $session = WhatsAppSession::ensureForUser($user);

        $status = $this->wa->getStatus($session->session_key);
        $sidecarOnline = $this->wa->isSidecarOnline();
        $remoteStatus = $status['status'] ?? null;
        $connected = (bool) ($status['connected'] ?? false);

        // Jangan tandai terputus hanya karena timeout/offline sementara dari sidecar.
        if (! $connected && $session->connected && in_array($remoteStatus, ['offline', 'error', null], true)) {
            $connected = true;
        }

        if ($connected !== $session->connected || $connected) {
            $session->update([
                'connected'    => $connected,
                'wa_number'    => $status['phone'] ?? $session->wa_number,
                'wa_name'      => $status['name'] ?? $session->wa_name,
                'connected_at' => $connected ? ($session->connected_at ?? now()) : null,
            ]);
            $session->refresh();
        }

        return response()->json([
            'connected'      => $connected,
            'session_exists' => true,
            'session_key'    => $session->session_key,
            'wilayah'        => $session->wilayah,
            'wa_number'      => $session->wa_number,
            'wa_name'        => $session->wa_name,
            'qr_code'        => $status['qrCode'] ?? null,
            'status'         => $status['status'] ?? ($connected ? 'ready' : 'disconnected'),
            'error'          => $status['error'] ?? null,
            'sidecar_online' => $sidecarOnline,
            'user_isolated'  => true,
        ]);
    }

    public function connect(): JsonResponse
    {
        $session = WhatsAppSession::ensureForUser(Auth::user());
        $result = $this->wa->connect($session->session_key);

        $qr = $result['qrCode'] ?? $result['qr_code'] ?? null;
        if ($qr) {
            $session->update(['qr_code' => $qr]);
        }

        // Tetap sukses untuk frontend polling meski sidecar sibuk boot
        if (($result['polling'] ?? false) && ! isset($result['success'])) {
            $result['success'] = true;
        }

        return response()->json($result);
    }

    public function qr(): JsonResponse
    {
        $session = WhatsAppSession::ensureForUser(Auth::user());
        $result  = $this->wa->getQr($session->session_key);

        $qr = $result['qrCode'] ?? null;
        if ($qr) {
            $session->update(['qr_code' => $qr]);
        }

        return response()->json([
            'success'   => $result['success'] ?? true,
            'connected' => $result['connected'] ?? false,
            'qr_code'   => $qr,
            'qrCode'    => $qr,
            'status'    => $result['status'] ?? null,
            'message'   => $result['message'] ?? null,
        ]);
    }

    public function reset(): JsonResponse
    {
        $session = WhatsAppSession::ensureForUser(Auth::user());
        $result  = $this->wa->reset($session->session_key);

        $session->update([
            'connected' => false,
            'wa_number' => null,
            'wa_name'   => null,
            'qr_code'   => null,
        ]);

        return response()->json($result);
    }

    public function disconnect(): JsonResponse
    {
        $user = Auth::user();

        if (! $user->isAdmin()) {
            return response()->json(['success' => false, 'error' => 'Hanya admin yang dapat memutuskan koneksi WA.'], 403);
        }

        $session = WhatsAppSession::ensureForUser($user);
        $result  = $this->wa->disconnect($session->session_key);

        $session->update(['connected' => false, 'connected_at' => null]);

        return response()->json($result);
    }

    public function logout(): JsonResponse
    {
        $user = Auth::user();

        if (! $user->isAdmin()) {
            return response()->json(['success' => false, 'error' => 'Hanya admin yang dapat logout WA.'], 403);
        }

        $session = WhatsAppSession::ensureForUser($user);
        $result  = $this->wa->logout($session->session_key);
        if (($result['success'] ?? false) === false) {
            $result['warning'] = $result['error'] ?? 'Sidecar tidak merespons, session lokal tetap dibersihkan.';
            $result['success'] = true;
        }

        $session->update([
            'connected'    => false,
            'wa_number'    => null,
            'wa_name'      => null,
            'qr_code'      => null,
            'connected_at' => null,
        ]);

        return response()->json($result);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $request->validate([
            'to'      => ['required', 'string', 'min:10', 'max:20'],
            'message' => ['required', 'string', 'max:4096'],
        ]);

        $user = Auth::user();
        $session = WhatsAppSession::connectedForWilayah($user->wilayah);

        if (! $session) {
            return response()->json(['success' => false, 'error' => 'WhatsApp wilayah Anda belum terhubung. Hubungi admin untuk scan QR.'], 422);
        }

        $ok = $this->wa->sendMessage($session->session_key, $request->to, $request->message);

        if (!$ok) {
            return response()->json([
                'success' => false, 
                'error' => 'Gagal mengirim pesan, pastikan WhatsApp terhubung dan nomor valid.'
            ], 500);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Heartbeat endpoint untuk WA Sidecar.
     * Sidecar kirim ping setiap 60 detik untuk update status session.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        // Validasi secret key
        if ($request->header('X-WA-Secret') !== config('services.wa_sidecar.secret')) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'session_key' => ['required', 'string'],
            'connected'   => ['required', 'boolean'],
            'timestamp'   => ['nullable', 'integer'],
        ]);

        $session = WhatsAppSession::where('session_key', $data['session_key'])->first();

        if (! $session) {
            return response()->json(['error' => 'Session not found'], 404);
        }

        // Update connected status dan last_heartbeat
        $session->update([
            'connected' => $data['connected'],
            'last_heartbeat' => now(),
        ]);

        return response()->json([
            'success' => true,
            'session_key' => $data['session_key'],
            'received_at' => now()->toIso8601String(),
        ]);
    }
}
