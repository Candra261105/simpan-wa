<?php

namespace App\Console\Commands;

use App\Models\Chat;
use Illuminate\Console\Command;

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
        $query  = Chat::where('created_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info("Dry run: {$query->count()} chat lebih tua dari {$cutoff->toDateTimeString()} akan dihapus (retensi {$days} hari).");

            return self::SUCCESS;
        }

        $deleted = 0;

        $query->orderBy('id')->chunkById(500, function ($chats) use (&$deleted) {
            $ids = $chats->pluck('id')->all();

            if ($ids === []) {
                return;
            }

            $deleted += Chat::whereIn('id', $ids)->delete();
        });

        $this->info("Retensi chat: {$deleted} chat lebih tua dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}
