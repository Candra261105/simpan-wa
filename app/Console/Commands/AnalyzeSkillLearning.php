<?php

namespace App\Console\Commands;

use App\Models\Skills\AnswerFeedback;
use App\Models\Skills\ContextCache;
use Illuminate\Console\Command;

class AnalyzeSkillLearning extends Command
{
    protected $signature = 'skills:analyze
        {--days=7 : Analisis data N hari terakhir}';

    protected $description = 'Analisis hasil learning dari skill system';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        $this->info('=== Analisis Skill Learning ===');
        $this->newLine();

        $totalContexts = ContextCache::count();
        $totalFeedbacks = AnswerFeedback::count();
        $recentFeedbacks = AnswerFeedback::where('created_at', '>=', now()->subDays($days))->count();

        $this->line("Total konteks ter-cache: {$totalContexts}");
        $this->line("Total feedback: {$totalFeedbacks}");
        $this->line("Feedback {$days} hari terakhir: {$recentFeedbacks}");
        $this->newLine();

        $helpful = AnswerFeedback::where('was_helpful', true)->count();
        $notHelpful = AnswerFeedback::where('was_helpful', false)->count();
        $totalRated = $helpful + $notHelpful;

        if ($totalRated > 0) {
            $accuracy = round(($helpful / $totalRated) * 100, 1);
            $this->line("Jawaban membantu: {$helpful}");
            $this->line("Jawaban tidak membantu: {$notHelpful}");
            $this->line("Akurasi: {$accuracy}%");
        }
        $this->newLine();

        $bySkill = AnswerFeedback::selectRaw('skill_used, COUNT(*) as total, SUM(CASE WHEN was_helpful = 1 THEN 1 ELSE 0 END) as helpful')
            ->groupBy('skill_used')
            ->get();

        if ($bySkill->isNotEmpty()) {
            $this->info('Akurasi per Skill:');
            $headers = ['Skill', 'Total', 'Membantu', 'Akurasi'];
            $rows = [];
            foreach ($bySkill as $row) {
                $acc = $row->total > 0 ? round(($row->helpful / $row->total) * 100, 1) . '%' : 'N/A';
                $rows[] = [$row->skill_used, $row->total, $row->helpful, $acc];
            }
            $this->table($headers, $rows);
        }
        $this->newLine();

        $frequentContexts = ContextCache::orderByDesc('frequency')->limit(10)->get();
        if ($frequentContexts->isNotEmpty()) {
            $this->info('Top 10 Konteks Pertanyaan Sering:');
            foreach ($frequentContexts as $ctx) {
                $hasYear = $ctx->year ? " [tahun:{$ctx->year}]" : '';
                $this->line("  [{$ctx->frequency}x] {$hasYear} " . mb_substr($ctx->question_sample, 0, 80));
            }
        }

        return Command::SUCCESS;
    }
}
