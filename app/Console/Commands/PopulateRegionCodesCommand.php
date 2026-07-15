<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Models\User;
use App\Models\WhatsAppSession;
use App\Services\RegionCodeService;
use Illuminate\Console\Command;

class PopulateRegionCodesCommand extends Command
{
    protected $signature = 'region:populate
                          {--table= : Specific table to populate (users, whatsapp_sessions, chats)}
                          {--dry-run : Show what would be updated without actually updating}';

    protected $description = 'Populate region_code for existing records based on wilayah name';

    public function handle(): int
    {
        $table = $this->option('table');
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->warn('🔍 DRY RUN MODE - No data will be updated');
            $this->newLine();
        }

        if (!$table || $table === 'users') {
            $this->populateUsers($isDryRun);
        }

        if (!$table || $table === 'whatsapp_sessions') {
            $this->populateWhatsAppSessions($isDryRun);
        }

        if (!$table || $table === 'chats') {
            $this->populateChats($isDryRun);
        }

        $this->newLine();
        if ($isDryRun) {
            $this->info('✅ Dry run completed. Run without --dry-run to apply changes.');
        } else {
            $this->info('✅ Region codes populated successfully!');
        }

        return self::SUCCESS;
    }

    private function populateUsers(bool $isDryRun): void
    {
        $this->info('📋 Processing Users table...');

        $users = User::whereNull('region_code')->orWhere('region_code', '')->get();
        
        if ($users->isEmpty()) {
            $this->line('   → No users to update');
            return;
        }

        $updated = 0;
        $notFound = 0;

        foreach ($users as $user) {
            $code = RegionCodeService::getCode($user->wilayah);
            
            if ($code) {
                if (!$isDryRun) {
                    $user->update(['region_code' => $code]);
                }
                $this->line("   ✓ {$user->nama} ({$user->wilayah}) → {$code}");
                $updated++;
            } else {
                $this->line("   ✗ {$user->nama} ({$user->wilayah}) → NOT FOUND");
                $notFound++;
            }
        }

        $this->newLine();
        $this->info("   Users: {$updated} updated, {$notFound} not found");
    }

    private function populateWhatsAppSessions(bool $isDryRun): void
    {
        $this->info('📋 Processing WhatsApp Sessions table...');

        $sessions = WhatsAppSession::whereNull('region_code')->orWhere('region_code', '')->get();
        
        if ($sessions->isEmpty()) {
            $this->line('   → No sessions to update');
            return;
        }

        $updated = 0;
        $notFound = 0;

        foreach ($sessions as $session) {
            $code = RegionCodeService::getCode($session->wilayah);
            
            if ($code) {
                if (!$isDryRun) {
                    $session->update(['region_code' => $code]);
                }
                $this->line("   ✓ Session {$session->session_key} ({$session->wilayah}) → {$code}");
                $updated++;
            } else {
                $this->line("   ✗ Session {$session->session_key} ({$session->wilayah}) → NOT FOUND");
                $notFound++;
            }
        }

        $this->newLine();
        $this->info("   WhatsApp Sessions: {$updated} updated, {$notFound} not found");
    }

    private function populateChats(bool $isDryRun): void
    {
        $this->info('📋 Processing Chats table...');

        $totalChats = Chat::whereNull('region_code')->orWhere('region_code', '')->count();
        
        if ($totalChats === 0) {
            $this->line('   → No chats to update');
            return;
        }

        $this->line("   Total chats to process: {$totalChats}");
        $this->newLine();

        $updated = 0;
        $notFound = 0;
        $bar = $this->output->createProgressBar($totalChats);
        $bar->start();

        // Process in chunks to avoid memory issues
        Chat::whereNull('region_code')->orWhere('region_code', '')->chunk(500, function ($chats) use (&$updated, &$notFound, $bar, $isDryRun) {
            foreach ($chats as $chat) {
                $code = RegionCodeService::getCode($chat->wilayah);
                
                if ($code) {
                    if (!$isDryRun) {
                        $chat->update(['region_code' => $code]);
                    }
                    $updated++;
                } else {
                    $notFound++;
                }
                
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info("   Chats: {$updated} updated, {$notFound} not found");
    }
}
