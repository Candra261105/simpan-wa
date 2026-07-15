<?php

namespace App\Console\Commands;

use App\Models\Chat;
use Illuminate\Console\Command;

class CleanInvalidQAPairsCommand extends Command
{
    protected $signature = 'qa:clean-invalid-pairs {--dry-run : Preview without making changes}';

    protected $description = 'Clean invalid Q&A pairs (song lyrics, spam, etc paired with real answers)';

    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->warn('🔍 DRY RUN MODE - No data will be modified');
        }

        $this->info('Searching for invalid Q&A pairs...');
        $this->newLine();

        // Get all answers that have replied_to_id
        $answers = Chat::whereNotNull('replied_to_id')
            ->where('direction', 'outbound')
            ->with('repliedTo')
            ->get();

        $invalidCount = 0;
        $validCount = 0;

        foreach ($answers as $answer) {
            if (!$answer->repliedTo) {
                continue;
            }

            $question = $answer->repliedTo->message ?? '';
            
            // Check if question is invalid (song lyrics, spam, etc)
            if ($this->isInvalidQuestion($question)) {
                $invalidCount++;
                
                $this->error("❌ Invalid pair found:");
                $this->line("   Question: " . $this->truncate($question, 80));
                $this->line("   Answer: " . $this->truncate($answer->message, 80));
                $this->line("   Answer ID: {$answer->id}");
                $this->newLine();

                if (!$isDryRun) {
                    // Remove the replied_to_id link
                    $answer->update(['replied_to_id' => null]);
                    $this->comment("   → replied_to_id cleared");
                }
            } else {
                $validCount++;
            }
        }

        $this->newLine();
        $this->info("=== Summary ===");
        $this->line("Valid pairs: {$validCount}");
        $this->line("Invalid pairs: {$invalidCount}");

        if ($invalidCount > 0) {
            if ($isDryRun) {
                $this->newLine();
                $this->warn("Run without --dry-run to clean these invalid pairs");
            } else {
                $this->newLine();
                $this->info("✅ Cleaned {$invalidCount} invalid pairs!");
            }
        } else {
            $this->newLine();
            $this->info("✅ No invalid pairs found!");
        }

        return Command::SUCCESS;
    }

    /**
     * Check if question text is invalid (song lyrics, spam, thank you, etc).
     */
    private function isInvalidQuestion(string $text): bool
    {
        if (strlen(trim($text)) < 5) {
            return true;
        }

        $lower = mb_strtolower($text);

        // Patterns that are clearly NOT questions
        $invalidPatterns = [
            '/^ok$/i',
            '/^oke$/i',
            '/^ya$/i',
            '/^tidak$/i',
            '/^terima\s*kasih/i',
            '/terimakasih\s*telah/i',
            '/^thank\s*you/i',
            '/^thanks/i',
            '/i\s+would\s+be\s+your/i',              // Lyrics: "In another life, I would be your girl"
            '/we\s+keep\s+all\s+our\s+promises/i',   // Lyrics: "We keep all our promises"
            '/against\s+the\s+world/i',              // Lyrics: "against the world"
            '/in\s+another\s+life/i',                // Lyrics: "In another life"
            '/telah\s+menonton/i',                   // "Terima kasih telah menonton"
            '/subscribe/i',                          // YouTube spam
            '/like\s+and\s+subscribe/i',            // YouTube spam
        ];

        foreach ($invalidPatterns as $pattern) {
            if (preg_match($pattern, $lower)) {
                return true; // Invalid question
            }
        }

        // If text is long (>150 chars) but has no question indicators, likely spam/lyrics
        $hasQuestionWord = preg_match(
            '/(apa|siapa|dimana|di\s*mana|kapan|bagaimana|berapa|kenapa|mengapa|apakah|bisakah|bolehkah|tolong|mohon|info|informasi)/i',
            $lower
        );
        $hasQuestionMark = str_contains($text, '?');

        if (strlen($text) > 150 && !$hasQuestionWord && !$hasQuestionMark) {
            return true; // Likely spam/lyrics
        }

        return false; // Likely valid question
    }

    private function truncate(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length) . '...';
    }
}
