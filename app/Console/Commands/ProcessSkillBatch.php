<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Services\Skills\ContextExtractor;
use App\Services\Skills\Skills\LearningSkill;
use Illuminate\Console\Command;

class ProcessSkillBatch extends Command
{
    protected $signature = 'skills:batch-process
        {--limit=200 : Jumlah chat yang diproses}
        {--rebuild : Proses ulang semua chat (tanpa batas waktu)}';

    protected $description = 'Batch process chat untuk learning skill system';

    public function handle(
        ContextExtractor $extractor,
        LearningSkill $learning,
    ): int {
        $limit = (int) $this->option('limit');

        $this->info('Memulai batch process skill learning...');
        $this->newLine();

        $query = Chat::where('direction', 'inbound')
            ->whereNotNull('message')
            ->where( function ($q) {
                $q->whereNull('intent_category')
                  ->orWhere('intent_category', '');
            });

        $total = $query->count();
        $this->line("Total chat inbound perlu diproses: {$total}");
        $this->line("Memproses {$limit} chat...");
        $this->newLine();

        $bar = $this->output->createProgressBar(min($limit, $total));
        $processed = 0;

        $query->limit($limit)
            ->chunk(50, function ($chats) use ($learning, $bar, &$processed) {
                foreach ($chats as $chat) {
                    try {
                        $learning->processInbound($chat);
                        $processed++;
                    } catch (\Throwable $e) {
                        $this->error("Error processing chat {$chat->id}: {$e->getMessage()}");
                    }
                    $bar->advance();
                }
            });

        $bar->finish();
        $this->newLine(2);
        $this->info("Selesai! {$processed} chat berhasil diproses.");

        return Command::SUCCESS;
    }
}
