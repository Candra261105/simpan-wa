<?php

namespace App\Services;

use App\Models\PiiAccessLog;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Pencatatan audit akses data pribadi (PII) pelanggan WhatsApp (A3).
 *
 * Setiap kali petugas membuka thread, mengekspor percakapan, meminta saran AI,
 * atau membalas pesan, layanan ini mencatat: siapa, kapan, chat/kontak mana,
 * aksi apa, dan dari alamat IP mana. Kegagalan audit tidak boleh memutus alur utama.
 */
class PiiAuditService
{
    public function log(
        string $action,
        ?string $contactNumber = null,
        ?string $chatId = null,
        array $context = [],
        ?string $userId = null,
    ): ?PiiAccessLog {
        try {
            $request = app()->runningInConsole() ? null : request();
            $user = Auth::user();

            return PiiAccessLog::create([
                'user_id' => $userId ?? $user?->id,
                'chat_id' => $chatId,
                'contact_number_masked' => $contactNumber ? PhoneNumber::mask($contactNumber) : null,
                'action' => $action,
                'context' => $context ?: null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent()
                    ? mb_substr($request->userAgent(), 0, 255)
                    : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('PiiAuditService: gagal mencatat audit', [
                'action' => $action,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
