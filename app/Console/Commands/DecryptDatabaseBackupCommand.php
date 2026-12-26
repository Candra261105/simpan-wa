<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Hanya memverifikasi dan mendekripsi backup lokal. Tidak mengimpor/menimpa DB.
 */
class DecryptDatabaseBackupCommand extends Command
{
    protected $signature = 'backup:decrypt {source : File .sql.gz.enc} {destination : File SQL baru (tidak boleh sudah ada)}';

    protected $description = 'Verifikasi integritas backup lalu dekripsi ke SQL baru, tanpa mengakses database';

    public function handle(): int
    {
        $source = (string) $this->argument('source');
        $destination = (string) $this->argument('destination');
        if (! is_file($source) || file_exists($destination)) {
            $this->error('File sumber tidak ada atau tujuan sudah ada.');

            return self::FAILURE;
        }
        $raw = file_get_contents($source);
        if ($raw === false || strlen($raw) < 71 || substr($raw, 0, 7) !== "SWABK1\0") {
            $this->error('Format backup tidak valid.');

            return self::FAILURE;
        }
        $key = app(DatabaseBackupCommand::class)->resolveEncryptionKey();
        $iv = substr($raw, 7, 16);
        $mac = substr($raw, 23, 32);
        $cipher = substr($raw, 55);
        $expected = hash_hmac('sha256', $iv.$cipher, hash('sha256', $key.'|hmac', true), true);
        if (! hash_equals($expected, $mac)) {
            $this->error('Kunci salah atau integritas backup tidak sesuai. Tidak ada file ditulis.');

            return self::FAILURE;
        }
        $compressed = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        $sql = $compressed === false ? false : gzdecode($compressed);
        if ($sql === false) {
            $this->error('Dekripsi/dekompresi gagal.');

            return self::FAILURE;
        }
        $out = fopen($destination, 'x');
        if ($out === false) {
            return self::FAILURE;
        }
        chmod($destination, 0600);
        try {
            if (fwrite($out, $sql) !== strlen($sql)) {
                throw new \RuntimeException('Penulisan SQL tidak lengkap.');
            }
        } finally {
            fclose($out);
        }
        $this->info('Backup terverifikasi dan didekripsi. Impor hanya ke database pemulihan terpisah.');

        return self::SUCCESS;
    }
}
