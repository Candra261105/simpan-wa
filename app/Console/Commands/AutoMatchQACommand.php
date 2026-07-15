<?php

namespace App\Console\Commands;

use App\Services\QuestionAnswerMatcher;
use Illuminate\Console\Command;

class AutoMatchQACommand extends Command
{
    protected $signature = 'chat:auto-match-qa 
                            {--limit=100 : Maksimal chat yang diproses}
                            {--validate : Validasi existing pairs}';

    protected $description = 'Auto-match pertanyaan dan jawaban menggunakan AI untuk FAQ clustering yang akurat';

    public function handle(QuestionAnswerMatcher $matcher): int
    {
        $this->info('🤖 AI Question-Answer Matcher');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        if ($this->option('validate')) {
            return $this->validatePairs($matcher);
        }

        return $this->autoMatch($matcher);
    }

    private function autoMatch(QuestionAnswerMatcher $matcher): int
    {
        $limit = (int) $this->option('limit');
        
        $this->info("📊 Memproses max {$limit} chat...");
        $this->newLine();

        $stats = $matcher->batchAutoMatch($limit);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Processed', $stats['processed']],
                ['Matched', $stats['matched']],
                ['Skipped', $stats['skipped']],
                ['Success Rate', $stats['processed'] > 0 
                    ? round(($stats['matched'] / $stats['processed']) * 100, 1) . '%' 
                    : 'N/A'],
            ]
        );

        if ($stats['matched'] > 0) {
            $this->info("✅ Berhasil match {$stats['matched']} pasangan Q&A!");
        } else {
            $this->warn('⚠️  Tidak ada pasangan baru yang di-match.');
        }

        return 0;
    }

    private function validatePairs(QuestionAnswerMatcher $matcher): int
    {
        $limit = (int) $this->option('limit');
        
        $this->info("🔍 Validasi existing Q&A pairs (max {$limit})...");
        $this->newLine();

        $mismatches = $matcher->validateExistingPairs($limit);

        if (empty($mismatches)) {
            $this->info('✅ Semua pasangan valid!');
            return 0;
        }

        $this->warn("⚠️  Ditemukan {" . count($mismatches) . "} pasangan yang mismatch:");
        $this->newLine();

        foreach ($mismatches as $mismatch) {
            $this->line("❌ Answer ID: {$mismatch['answer_id']}");
            $this->line("   Question: " . substr($mismatch['question'], 0, 60) . '...');
            $this->line("   Answer: " . substr($mismatch['answer'], 0, 60) . '...');
            $this->newLine();
        }

        return 1;
    }
}
