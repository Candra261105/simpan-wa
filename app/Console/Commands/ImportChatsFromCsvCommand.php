<?php

namespace App\Console\Commands;

use App\Models\Chat;
use App\Support\WilayahCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportChatsFromCsvCommand extends Command
{
    protected $signature = 'import:chats {file : Path to CSV file}';

    protected $description = 'Import real chat data from inbound_chats_simple.csv';

    public function handle(): int
    {
        $filePath = $this->argument('file');

        if (!file_exists($filePath)) {
            $this->error("File tidak ditemukan: {$filePath}");
            return Command::FAILURE;
        }

        $this->info("Membaca file: {$filePath}");

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            $this->error("Gagal membuka file CSV");
            return Command::FAILURE;
        }

        // Skip header
        $header = fgetcsv($handle, 0, "\t");
        
        $imported = 0;
        $skipped = 0;
        $bar = $this->output->createProgressBar();
        $bar->start();

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle, 0, "\t")) !== false) {
                if (count($row) < 7) {
                    $skipped++;
                    continue;
                }

                list($contactName, $contactNumber, $message, $timestamp, $sentiment, $intentCategory, $messageType) = $row;

                // Format nomor WhatsApp
                $waNumber = $this->formatPhoneNumber($contactNumber);
                
                // Create atau update chat
                Chat::updateOrCreate(
                    [
                        'contact_number' => $waNumber,
                        'timestamp' => $timestamp,
                    ],
                    [
                        'id' => (string) Str::uuid(),
                        'direction' => 'inbound',
                        'status' => 'unread',
                        'wilayah' => WilayahCatalog::PROVINSI,
                        'region_code' => '1900',
                        'contact_name' => $contactName,
                        'contact_number' => $waNumber,
                        'message' => $message,
                        'message_type' => $messageType,
                        'sentiment' => $sentiment !== 'netral' ? $sentiment : null,
                        'intent_category' => $intentCategory !== 'lainnya' ? $intentCategory : null,
                        'is_group' => false,
                        'is_auto_replied' => false,
                    ]
                );

                $imported++;
                $bar->advance();
            }

            DB::commit();
            $bar->finish();
            $this->newLine();
            $this->info("✅ Import selesai!");
            $this->line("   Imported: {$imported}");
            $this->line("   Skipped: {$skipped}");

            return Command::SUCCESS;

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("Error: " . $e->getMessage());
            return Command::FAILURE;
        } finally {
            fclose($handle);
        }
    }

    private function formatPhoneNumber(string $number): string
    {
        // Remove non-numeric characters
        $number = preg_replace('/[^0-9]/', '', $number);
        
        // Ensure starts with country code
        if (substr($number, 0, 2) === '62') {
            return $number . '@c.us';
        }
        
        if (substr($number, 0, 1) === '0') {
            return '62' . substr($number, 1) . '@c.us';
        }
        
        return $number . '@c.us';
    }
}
