<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * H5 — Backup database harian terenkripsi + unggah ke penyimpanan eksternal.
 *
 * Alur: mysqldump → gzip → AES-256-CBC + HMAC-SHA256 → simpan lokal & unggah
 * ke disk `BACKUP_DISK` (local | s3 | minio via endpoint S3).
 * Format file: SWABK1\0 + IV(16) + HMAC(32) + ciphertext.
 */
class DatabaseBackupCommand extends Command
{
    protected $signature = 'backup:database
                            {--keep-days= : Jumlah hari retensi (default: BACKUP_KEEP_DAYS)}
                            {--disk= : Disk tujuan unggah (default: BACKUP_DISK)}';

    protected $description = 'Backup database MySQL terenkripsi lalu unggah ke disk backup';

    public function handle(): int
    {
        $this->info('🔄 Memulai backup database terenkripsi...');

        $connection = config('database.default');
        $dbConf = config("database.connections.{$connection}", []);
        $driver = $dbConf['driver'] ?? 'mysql';

        if ($driver !== 'mysql') {
            $this->error('❌ Backup hanya mendukung koneksi MySQL/MariaDB.');

            return self::FAILURE;
        }

        $dbHost = $dbConf['host'] ?? '127.0.0.1';
        $dbPort = (int) ($dbConf['port'] ?? 3306);
        $dbName = $dbConf['database'] ?? '';
        $dbUser = $dbConf['username'] ?? 'root';
        $dbPass = (string) ($dbConf['password'] ?? '');

        if ($dbName === '') {
            $this->error('❌ Nama database belum dikonfigurasi.');

            return self::FAILURE;
        }

        $mysqldump = $this->findMysqldumpPath();
        if ($mysqldump === '') {
            $this->error('❌ mysqldump tidak ditemukan. Pastikan client MySQL terpasang.');

            return self::FAILURE;
        }

        $backupDir = storage_path('app/backups');
        if (! is_dir($backupDir)) {
            mkdir($backupDir, 0750, true);
        }

        $timestamp = now()->format('Y-m-d_His');
        $baseName = "backup_{$this->safeName($dbName)}_{$timestamp}";
        $sqlPath = "{$backupDir}/{$baseName}.sql";
        $gzPath = $sqlPath.'.gz';
        $encPath = $gzPath.'.enc';
        $finalName = $baseName.'.sql.gz.enc';

        try {
            $this->dumpDatabase($mysqldump, $dbHost, $dbPort, $dbUser, $dbPass, $dbName, $sqlPath);

            if (! is_file($sqlPath) || filesize($sqlPath) === 0) {
                throw new \RuntimeException('File dump kosong atau tidak terbentuk');
            }

            $this->compress($sqlPath, $gzPath);
            @unlink($sqlPath);

            $this->encrypt($gzPath, $encPath);
            @unlink($gzPath);

            $diskName = (string) ($this->option('disk') ?: config('services.backup.disk', 'local'));
            $remote = 'backups/'.$finalName;
            $size = filesize($encPath);

            if ($diskName !== 'local') {
                $stream = fopen($encPath, 'rb');
                try {
                    if (! Storage::disk($diskName)->put($remote, $stream, ['visibility' => 'private'])) {
                        throw new \RuntimeException('Unggah backup gagal; salinan lokal dipertahankan.');
                    }
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                @unlink($encPath);
                $this->info("☁️  Backup diunggah ke disk '{$diskName}': {$remote}");
            } else {
                $this->info('💾 Backup tersimpan lokal terenkripsi: storage/app/backups/'.$finalName);
            }

            Log::info('Backup database selesai', [
                'file' => $finalName,
                'disk' => $diskName,
                'size' => $size,
            ]);

            $keepDays = (int) ($this->option('keep-days') ?: config('services.backup.keep_days', 14));
            $this->cleanOldBackups($backupDir, $keepDays);
            if ($diskName !== 'local') {
                $this->cleanOldRemoteBackups($diskName, $keepDays);
            }

            $this->info("✅ Backup terenkripsi selesai: {$finalName}");

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('Backup database gagal', ['error' => $e->getMessage()]);
            $this->error('❌ Backup gagal: '.$e->getMessage());

            foreach ([$sqlPath, $gzPath] as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }

            return self::FAILURE;
        }
    }

    private function dumpDatabase(
        string $mysqldump,
        string $host,
        int $port,
        string $user,
        string $pass,
        string $database,
        string $outputPath
    ): void {
        $cmd = [
            $mysqldump,
            '-h', $host,
            '-P', (string) $port,
            '-u', $user,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            $database,
        ];

        $env = array_merge(getenv() ?: [], $_ENV, ['MYSQL_PWD' => $pass]);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $outputPath, 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($cmd, $descriptors, $pipes, null, $env);

        if (! is_resource($process)) {
            throw new \RuntimeException('Gagal menjalankan mysqldump');
        }

        fclose($pipes[0]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($process);

        if ($code !== 0) {
            throw new \RuntimeException('mysqldump gagal (kode '.$code.'): '.trim((string) $stderr));
        }
    }

    private function compress(string $source, string $destination): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($destination, 'wb6');

        if ($in === false || $out === false) {
            throw new \RuntimeException('Gagal membuka file untuk kompresi');
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1024 * 512));
        }

        fclose($in);
        gzclose($out);
    }

    private function encrypt(string $source, string $destination): void
    {
        $plain = file_get_contents($source);
        if ($plain === false) {
            throw new \RuntimeException('Gagal membaca file terkompresi');
        }

        $key = $this->resolveEncryptionKey();
        $macKey = hash('sha256', $key.'|hmac', true);
        $iv = random_bytes(16);

        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \RuntimeException('Enkripsi backup gagal');
        }

        $hmac = hash_hmac('sha256', $iv.$cipher, $macKey, true);
        $output = 'SWABK1'."\0".$iv.$hmac.$cipher;

        if (file_put_contents($destination, $output, LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menulis file backup terenkripsi');
        }
        @chmod($destination, 0600);
    }

    public function resolveEncryptionKey(): string
    {
        $configured = (string) config('services.backup.encryption_key', '');

        if ($configured !== '') {
            $decoded = str_starts_with($configured, 'base64:')
                ? base64_decode(substr($configured, 7), true)
                : base64_decode($configured, true);

            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }

            return hash('sha256', $configured, true);
        }

        $appKey = (string) config('app.key');
        if ($appKey === '') {
            throw new \RuntimeException('APP_KEY atau BACKUP_ENCRYPTION_KEY wajib diisi.');
        }
        $decoded = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7), true) : $appKey;

        return hash('sha256', 'backup|'.($decoded ?: $appKey), true);
    }

    private function findMysqldumpPath(): string
    {
        $candidates = PHP_OS_FAMILY === 'Windows'
            ? ['mysqldump', 'C:\\laragon\\bin\\mysql\\mysql-8.0\\bin\\mysqldump.exe', 'C:\\xampp\\mysql\\bin\\mysqldump.exe']
            : ['mysqldump', '/usr/bin/mysqldump', '/usr/local/bin/mysqldump', '/opt/homebrew/bin/mysqldump'];

        foreach ($candidates as $candidate) {
            if (str_contains($candidate, DIRECTORY_SEPARATOR) && is_file($candidate)) {
                return $candidate;
            }

            $which = PHP_OS_FAMILY === 'Windows' ? 'where' : 'which';
            exec($which.' '.escapeshellarg($candidate).' 2>/dev/null', $out, $code);
            if ($code === 0 && ! empty($out[0])) {
                return trim($out[0]);
            }
        }

        return '';
    }

    private function cleanOldBackups(string $dir, int $keepDays): void
    {
        $cutoff = now()->subDays(max(1, $keepDays))->timestamp;

        foreach (glob($dir.'/backup_*.{sql,sql.gz,sql.gz.enc}', GLOB_BRACE) ?: [] as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    private function cleanOldRemoteBackups(string $disk, int $keepDays): void
    {
        try {
            $cutoff = now()->subDays(max(1, $keepDays))->timestamp;
            foreach (Storage::disk($disk)->files('backups') as $file) {
                if (Storage::disk($disk)->lastModified($file) < $cutoff) {
                    Storage::disk($disk)->delete($file);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membersihkan backup lama di remote disk', ['disk' => $disk, 'error' => $e->getMessage()]);
        }
    }

    private function safeName(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '_', $name) ?: 'database';
    }
}
