<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Services\KnowledgeBaseService;
use App\Services\MessageEnrichmentService;
use Illuminate\Console\Command;

class EnrichChatsCommand extends Command
{
    protected $signature = 'chats:enrich
        {--batch=50 : Jumlah chat per batch}
        {--knowledge : Juga bangun knowledge base dari Q&A}
        {--force : Proses ulang chat yang sudah di-enrich}';

    protected $description = 'AI enrichment untuk semua chat yang belum diproses';

    public function handle(MessageEnrichmentService $enricher, KnowledgeBaseService $kb): int
    {
        $batch = (int) $this->option('batch');
        $force = $this->option('force');

        $query = Chat::inbound();
        if (!$force) {
            $query->whereNull('intent_category');
        }

        $total = $query->count();
        $this->info("Memproses {$total} chat...");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $processed = 0;
        $failed = 0;

        $query->chunk($batch, function ($chats) use ($enricher, $kb, $bar, &$processed, &$failed) {
            $result = $enricher->enrichBatch($chats);
            $processed += $result['processed'];
            $failed += $result['failed'];
            $bar->advance($chats->count());
        });

        $bar->finish();
        $this->newLine();
        $this->info("Enrich selesai: {$processed} diproses, {$failed} gagal");

        if ($this->option('knowledge')) {
            $this->info("Membangun knowledge base...");
            $kbResult = $kb->batchBuild(200);
            $this->info("Knowledge base: {$kbResult['created']} dibuat, {$kbResult['updated']} diperbarui, {$kbResult['skipped']} dilewati");
        }

        return Command::SUCCESS;
    }
}
