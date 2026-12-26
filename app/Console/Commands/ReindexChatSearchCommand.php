<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Support\ChatSearchIndex;
use Illuminate\Console\Command;

/**
 * Bangun ulang blind index pencarian untuk seluruh chat (termasuk soft-deleted).
 * Wajib dijalankan setelah `chats:encrypt-pii` atau saat pertama kali memasang
 * fitur pencarian terenkripsi.
 */
class ReindexChatSearchCommand extends Command
{
    protected $signature = 'chats:reindex-search {--chunk=300}';

    protected $description = 'Bangun ulang index pencarian teks terenkripsi (chat_search_tokens)';

    public function handle(): int
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $total = 0;
        $failed = 0;
        $started = microtime(true);

        Chat::withTrashed()
            ->select(['id', 'contact_number', 'contact_name', 'message', 'transcription'])
            ->orderBy('id')
            ->chunkById($chunk, function ($chats) use (&$total, &$failed) {
                foreach ($chats as $chat) {
                    ChatSearchIndex::sync($chat) ? $total++ : $failed++;
                }
            });

        $elapsed = round(microtime(true) - $started, 1);
        $this->info("Selesai: {$total} chat diindeks dalam {$elapsed} detik.");

        if ($failed) {
            $this->error("Gagal mengindeks {$failed} chat; jalankan ulang setelah memperbaiki database.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
