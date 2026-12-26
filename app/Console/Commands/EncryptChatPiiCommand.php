<?php

namespace App\Console\Commands;

use App\Casts\DeterministicEncrypted;
use App\Casts\EncryptedPii;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A2 — Enkripsi data PII legacy pada tabel chats (plaintext → terenkripsi).
 *
 * Aman dijalankan berulang: baris yang sudah terenkripsi dilewati.
 */
class EncryptChatPiiCommand extends Command
{
    protected $signature = 'chats:encrypt-pii {--chunk=500} {--dry-run}';

    protected $description = 'Enkripsi nomor kontak, nama kontak, isi chat, transkripsi, dan ringkasan AI yang masih plaintext';

    public function handle(): int
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');
        $total = 0;

        DB::table('chats')
            ->select(['id', 'contact_number', 'contact_name', 'message', 'transcription', 'ai_summary'])
            ->orderBy('id')
            ->chunk($chunk, function ($rows) use ($dryRun, &$total) {
                foreach ($rows as $row) {
                    $updates = [];

                    if ($row->contact_number !== null && ! str_starts_with((string) $row->contact_number, DeterministicEncrypted::PREFIX)) {
                        $updates['contact_number'] = DeterministicEncrypted::encryptValue(
                            DeterministicEncrypted::decryptValue((string) $row->contact_number));
                    }

                    foreach (['contact_name', 'message', 'transcription', 'ai_summary'] as $col) {
                        if ($row->{$col} !== null && ! str_starts_with((string) $row->{$col}, EncryptedPii::PREFIX)) {
                            $updates[$col] = EncryptedPii::encryptValue((string) $row->{$col});
                        }
                    }

                    if ($row->message !== null && ! str_starts_with((string) $row->message, EncryptedPii::PREFIX)) {
                        $plain = (string) $row->message;
                    } else {
                        $plain = EncryptedPii::decryptValue($row->message !== null ? (string) $row->message : null);
                    }

                    $hash = EncryptedPii::hashValue($plain);
                    if ($hash !== null) {
                        $updates['message_hash'] = $hash;
                    }

                    if ($updates === []) {
                        continue;
                    }

                    $total++;

                    if (! $dryRun) {
                        DB::table('chats')->where('id', $row->id)->update($updates);
                    }
                }
            });

        $this->info(($dryRun ? '[DRY RUN] ' : '')."Selesai. {$total} baris ".($dryRun ? 'akan dienkripsi.' : 'dienkripsi.'));

        return self::SUCCESS;
    }
}
