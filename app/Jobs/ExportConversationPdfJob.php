<?php

namespace App\Jobs;

use App\Models\Chat;
use App\Models\User;
use App\Services\PiiAuditService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class ExportConversationPdfJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(public string $exportId, public string $chatId, public string $userId)
    {
        $this->onQueue('exports');
    }

    public function handle(PiiAuditService $audit): void
    {
        $key = 'chat-export:'.$this->exportId;
        $state = Cache::get($key);
        if (! $state) {
            return;
        }
        $user = User::where('status', 'aktif')->findOrFail($this->userId);
        $chat = Chat::forUser($user)->findOrFail($this->chatId);
        $query = Chat::where('wilayah', $chat->wilayah)->where('contact_number', $chat->contact_number);
        if ((clone $query)->count() > 5000) {
            $this->failed(new \RuntimeException('Percakapan melebihi batas 5.000 pesan. Gunakan ekspor per periode.'));

            return;
        }
        $messages = $query->orderBy('timestamp')->get();
        $bytes = Pdf::loadView('chat.pdf', [
            'messages' => $messages,
            'decoded' => $chat->contact_number,
            'contactName' => $chat->contact_name,
            'wilayah' => $chat->wilayah,
            'periodLabel' => 'Arsip percakapan',
            'exportDate' => now()->translatedFormat('d F Y, H:i').' WIB',
        ])->setPaper('a4')->output();
        // Tidak ada PDF plaintext di lokasi publik ataupun payload Redis.
        Storage::disk('local')->put('exports/'.$this->exportId.'.enc', Crypt::encryptString($bytes));
        Cache::put($key, array_merge($state, ['status' => 'ready']), now()->addHour());
        $audit->log('chat.export_generated', $chat->contact_number, $chat->id, [], $user->id);
    }

    public function failed(?\Throwable $exception): void
    {
        $key = 'chat-export:'.$this->exportId;
        $state = Cache::get($key);
        if ($state) {
            Cache::put($key, array_merge($state, [
                'status' => 'failed', 'message' => 'Ekspor gagal. Periksa batas ukuran dan hubungi administrator.',
            ]), now()->addHour());
        }
    }
}
