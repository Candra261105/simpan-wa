<?php

namespace App\Jobs;

use App\Models\Chat;
use App\Models\WhatsAppSession;
use App\Services\KnowledgeBaseService;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Bot hanya boleh mengirim knowledge yang sudah direview dan berkeyakinan tinggi.
 * AI bebas dipakai untuk saran petugas, bukan dianggap sebagai jawaban terverifikasi.
 */
class ReplyFromReviewedKnowledgeJob implements ShouldQueue
{
    use Queueable;

    // Hindari mengirim ulang setelah timeout ambigu di jaringan WhatsApp.
    public int $tries = 1;

    public function __construct(public string $chatId) {}

    public function handle(KnowledgeBaseService $kb, WhatsAppService $wa): void
    {
        if (! config('services.auto_reply.enabled')) {
            return;
        }
        $chat = Chat::find($this->chatId);
        if (! $chat || $chat->direction !== 'inbound' || $chat->needs_human || $chat->assigned_to) {
            return;
        }
        $lock = Cache::lock('bot-reply:'.$chat->id, 120);
        if (! $lock->get()) {
            return;
        }
        try {
            if ($chat->replies()->exists()) {
                return;
            }
            $session = WhatsAppSession::connectedForWilayah($chat->wilayah);
            if (! $session) {
                return;
            }
            $wa->sendTyping($session->session_key, $chat->contact_number);
            $answer = $kb->findAnswer((string) ($chat->transcription ?: $chat->message), $chat->wilayah);
            if (! $answer) {
                $chat->update(['needs_human' => true, 'priority' => 'high', 'escalated_at' => now()]);

                return;
            }
            // Tinjau kembali setelah pencarian, karena petugas bisa mengambil alih.
            $chat->refresh();
            if ($chat->needs_human || $chat->assigned_to || $chat->replies()->exists()) {
                return;
            }
            if (! $wa->sendMessageWithQuote($session->session_key, $chat->contact_number, $answer, $chat->wa_message_id)) {
                $chat->update(['needs_human' => true, 'priority' => 'high', 'escalated_at' => now()]);

                return;
            }
            Chat::create([
                'replied_to_id' => $chat->id,
                'contact_number' => $chat->contact_number,
                'contact_name' => $chat->contact_name,
                'message' => $answer,
                'direction' => 'outbound', 'status' => 'replied',
                'wilayah' => $chat->wilayah, 'user_id' => $chat->user_id,
                'is_auto_replied' => true, 'timestamp' => now(),
                'dedup_hash' => hash('sha256', 'bot-reply|'.$chat->id),
            ]);
            $chat->update(['status' => 'replied', 'is_auto_replied' => true, 'replied_at' => now()]);
        } finally {
            $lock->release();
        }
    }
}
