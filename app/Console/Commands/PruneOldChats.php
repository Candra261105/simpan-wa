<?php

namespace App\Console\Commands;

use App\Casts\DeterministicEncrypted;
use App\Models\Chat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class PruneOldChats extends Command
{
    protected $signature = 'chats:prune
        {--days= : Batas retensi dalam hari (default dari CHAT_RETENTION_DAYS)}
        {--dry-run : Tampilkan jumlah chat terdampak tanpa menghapus}';

    protected $description = 'Hapus percakapan yang lebih tua dari batas retensi data (UU PDP)';

    public function handle(): int
    {
        $daysOption = $this->option('days');
        $days = $daysOption !== null
            ? (int) $daysOption
            : (int) config('services.retention.chat_days', 0);

        if ($days <= 0) {
            $this->info('Retensi chat nonaktif (CHAT_RETENTION_DAYS=0). Tidak ada data dihapus.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $query = Chat::withTrashed()->where('created_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$query->count()} chat lebih tua dari {$cutoff->toDateTimeString()} akan dihapus (retensi {$days} hari).");

            return self::SUCCESS;
        }

        $deleted = 0;

        $query->chunkById(200, function ($chats) use (&$deleted) {
            foreach ($chats as $chat) {
                // Retensi berbeda dengan tombol hapus UI: data lama benar-benar
                // dimusnahkan, termasuk soft-deleted, indeks dan lampiran terkait.
                foreach (['media_path', 'screenshot_path', 'tts_audio_path'] as $field) {
                    $path = $chat->getAttribute($field);
                    if ($path && ! str_contains($path, '..')) {
                        Storage::disk('public')->delete($path);
                    }
                }
                DB::transaction(function () use ($chat) {
                    foreach (['chat_notes', 'template_usages', 'message_tags'] as $table) {
                        if (Schema::hasTable($table)) {
                            DB::table($table)->where('chat_id', $chat->id)->delete();
                        }
                    }
                    $contact = $chat->contact_number;
                    $wilayah = $chat->wilayah;
                    $chat->forceDelete();
                    if (! Chat::withTrashed()->where('wilayah', $wilayah)->where('contact_number', $contact)->exists()) {
                        foreach (['chat_notes', 'conversation_summaries'] as $table) {
                            if (Schema::hasTable($table)) {
                                DB::table($table)->where('wilayah', $wilayah)
                                    ->where('contact_number', DeterministicEncrypted::encryptValue($contact))->delete();
                            }
                        }
                    }
                });
                $deleted++;
            }
        });

        $this->info("Retensi chat: {$deleted} chat lebih tua dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}
