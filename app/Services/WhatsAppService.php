<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    private string $sidecarUrl;

    private string $secret;

    public function __construct()
    {
        $this->sidecarUrl = config('services.wa_sidecar.url', 'http://127.0.0.1:3001');
        $this->secret = (string) config('services.wa_sidecar.secret');
        if (empty($this->secret)) {
            throw new \RuntimeException('WA_SECRET tidak boleh kosong. Atur di .env');
        }
    }

    /**
     * Header autentikasi wajib untuk semua request ke sidecar.
     */
    private function http(int $timeout = 10)
    {
        return Http::timeout($timeout)
            ->withHeaders([
                'X-WA-Secret' => $this->secret,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ]);
    }

    /**
     * Cek status koneksi session.
     */
    public function getStatus(string $sessionKey): array
    {
        try {
            $r = $this->http(1)->get("{$this->sidecarUrl}/session/{$sessionKey}/status");
            if ($r->successful()) {
                $data = $r->json();
                $data['connected'] = ($data['connected'] ?? false) || ($data['status'] ?? '') === 'ready';
                $data['phone'] = $data['phone'] ?? $data['wa_number'] ?? null;

                return $data;
            }

            $body = $r->json();

            return [
                'connected' => false,
                'qrCode' => null,
                'status' => $body['status'] ?? 'error',
                'error' => $body['error'] ?? 'Sidecar mengembalikan status gagal',
            ];
        } catch (\Throwable $e) {
            Log::warning("WA getStatus error [{$sessionKey}]: ".$e->getMessage());

            return ['connected' => false, 'qrCode' => null, 'status' => 'offline', 'error' => $e->getMessage()];
        }
    }

    /**
     * Mulai koneksi / generate QR.
     */
    public function connect(string $sessionKey): array
    {
        try {
            $r = $this->http(90)->post("{$this->sidecarUrl}/session/{$sessionKey}/connect");

            if ($r->successful()) {
                return $r->json() ?? ['success' => true, 'polling' => true, 'status' => 'initializing'];
            }

            return ['success' => false, 'error' => $r->body() ?: 'Sidecar menolak permintaan connect'];
        } catch (\Throwable $e) {
            Log::error("WA connect error [{$sessionKey}]: ".$e->getMessage());

            // Sidecar sibuk boot Chromium — anggap inisiasi dimulai, lanjut poll /qr
            if (str_contains($e->getMessage(), 'Empty reply')
                || str_contains($e->getMessage(), 'timed out')
                || str_contains($e->getMessage(), 'Connection refused')) {
                return [
                    'success' => true,
                    'polling' => true,
                    'status' => 'initializing',
                    'message' => 'Sidecar sedang memuat. Lanjutkan polling QR...',
                    'warning' => $e->getMessage(),
                ];
            }

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Ambil QR terbaru (polling dari frontend saat status initializing).
     */
    public function getQr(string $sessionKey): array
    {
        try {
            $r = $this->http(8)->get("{$this->sidecarUrl}/session/{$sessionKey}/qr");

            return $r->json() ?? ['success' => false, 'qrCode' => null];
        } catch (\Throwable $e) {
            Log::warning("WA getQr error [{$sessionKey}]: ".$e->getMessage());

            return ['success' => false, 'qrCode' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Putuskan koneksi (bisa reconnect).
     */
    public function disconnect(string $sessionKey): array
    {
        try {
            $r = $this->http(10)->post("{$this->sidecarUrl}/session/{$sessionKey}/disconnect");

            return $r->json() ?? ['success' => false];
        } catch (\Throwable $e) {
            Log::error("WA disconnect error [{$sessionKey}]: ".$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Logout WA permanen (hapus session, harus scan QR baru).
     */
    public function logout(string $sessionKey): array
    {
        try {
            $r = $this->http(15)->post("{$this->sidecarUrl}/session/{$sessionKey}/logout");
            $body = $r->json() ?? [];

            return $body + ['success' => $r->successful()];
        } catch (\Throwable $e) {
            Log::error("WA logout error [{$sessionKey}]: ".$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Kirim pesan teks dengan quote/reply ke pesan tertentu.
     *
     * @param  string  $sessionKey  Session key WhatsApp
     * @param  string  $to  Nomor tujuan
     * @param  string  $message  Pesan yang akan dikirim
     * @param  string  $quotedMsgId  ID pesan yang akan di-quote (optional)
     */
    public function sendMessageWithQuote(string $sessionKey, string $to, string $message, ?string $quotedMsgId = null): bool
    {
        try {
            $payload = [
                'to' => $to,
                'message' => $message,
            ];

            // Jika ada quotedMsgId, tambahkan ke payload
            if ($quotedMsgId) {
                $payload['quotedMessageId'] = $quotedMsgId;
            }

            $r = $this->http(15)->post("{$this->sidecarUrl}/session/{$sessionKey}/send", $payload);

            return $r->successful() && $r->json('success');
        } catch (\Throwable $e) {
            Log::error("WA sendMessageWithQuote error [{$sessionKey}]: ".$e->getMessage());

            return false;
        }
    }

    /**
     * C3 — kirim indikator "sedang mengetik" ke kontak (best-effort, tidak melempar error).
     */
    public function sendTyping(string $sessionKey, string $to): void
    {
        try {
            // C1 — bila Redis pub/sub aktif, kirim lewat channel perintah (non-blocking).
            $bus = app(WaRealtimeBus::class);
            if ($bus->enabled() && $bus->publishCommand($sessionKey, 'typing', ['to' => $to])) {
                return;
            }

            $this->http(2)->post("{$this->sidecarUrl}/session/{$sessionKey}/typing", ['to' => $to]);
        } catch (\Throwable $e) {
            Log::debug("WA sendTyping dilewati [{$sessionKey}]: ".$e->getMessage());
        }
    }

    /**
     * Kirim pesan teks.
     */
    public function sendMessage(string $sessionKey, string $to, string $message): bool
    {
        return $this->sendMessageWithQuote($sessionKey, $to, $message, null);
    }

    /**
     * Kirim media (gambar, dokumen, dll) dari path file lokal.
     */
    public function sendMedia(
        string $sessionKey,
        string $to,
        string $filePath,
        string $caption = ''
    ): bool {
        try {
            if (! file_exists($filePath)) {
                Log::error("WA sendMedia: file tidak ditemukan: {$filePath}");

                return false;
            }

            $r = Http::timeout(30)
                ->withHeaders([
                    'X-WA-Secret' => $this->secret,
                    'Accept' => 'application/json',
                ])
                ->attach('file', file_get_contents($filePath), basename($filePath))
                ->post("{$this->sidecarUrl}/session/{$sessionKey}/send-media", [
                    'to' => $to,
                    'caption' => $caption,
                ]);

            return $r->successful() && $r->json('success');
        } catch (\Throwable $e) {
            Log::error("WA sendMedia error [{$sessionKey}]: ".$e->getMessage());

            return false;
        }
    }

    /**
     * Kirim pesan audio (voice note) dari path file lokal.
     */
    public function sendAudio(string $sessionKey, string $to, string $audioPath): bool
    {
        try {
            if (! file_exists($audioPath)) {
                Log::error("WA sendAudio: file tidak ditemukan: {$audioPath}");

                return false;
            }

            $r = Http::timeout(30)
                ->withHeaders([
                    'X-WA-Secret' => $this->secret,
                    'Accept' => 'application/json',
                ])
                ->attach('audio', file_get_contents($audioPath), basename($audioPath), [
                    'Content-Type' => 'audio/ogg',
                ])
                ->post("{$this->sidecarUrl}/session/{$sessionKey}/send-audio", ['to' => $to]);

            return $r->successful() && $r->json('success');
        } catch (\Throwable $e) {
            Log::error("WA sendAudio error [{$sessionKey}]: ".$e->getMessage());

            return false;
        }
    }

    /**
     * Cek apakah sidecar Node.js berjalan.
     */
    public function isSidecarOnline(): bool
    {
        try {
            $r = Http::timeout(3)->get("{$this->sidecarUrl}/health");

            return $r->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    public function reset(string $sessionKey): array
    {
        try {
            $r = $this->http(30)->post("{$this->sidecarUrl}/session/{$sessionKey}/reset");

            return $r->json() ?? ['success' => false];
        } catch (\Throwable $e) {
            Log::error("WA reset error [{$sessionKey}]: ".$e->getMessage());

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
