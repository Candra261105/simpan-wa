<?php

namespace App\Console\Commands;

use App\Models\ProviderApiKey;
use Illuminate\Console\Command;

class ResetTokenUsageCommand extends Command
{
    protected $signature = 'ai:reset-token-usage {--limit=1000000 : Default monthly token limit to set if none exists}';

    protected $description = 'Reset tokens_used counter for all provider API keys';

    public function handle(): int
    {
        $defaultLimit = (int) $this->option('limit');

        $updated = ProviderApiKey::query()->update([
            'tokens_used' => 0,
            'monthly_token_limit' => $defaultLimit,
        ]);

        $this->info("Reset tokens_used for {$updated} API keys.");
        $this->info("Default monthly_token_limit set to {$defaultLimit}.");

        return self::SUCCESS;
    }
}
