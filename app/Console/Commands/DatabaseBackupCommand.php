<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class DatabaseBackupCommand extends Command
{
    protected $signature = 'backup:database {--keep-days=7 : Number of days to keep backups}';
    protected $description = 'Backup database MySQL ke file SQL';

    public function handle(): int
    {
        $this->info('🔄 Starting database backup...');

        $dbHost = config('database.connections.mysql.host');
        $dbPort = config('database.connections.mysql.port', 3306);
        $dbName = config('database.connections.mysql.database');
        $dbUser = config('database.connections.mysql.username');
        $dbPass = config('database.connections.mysql.password');

        // Validasi konfigurasi
        if (empty($dbName)) {
            $this->error('❌ Database name not configured!');
            return Command::FAILURE;
        }

        // Path backup
        $backupDir = storage_path('app/backups');
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $timestamp = now()->format('Y-m-d_His');
        $filename = "backup_{$dbName}_{$timestamp}.sql";
        $filepath = "{$backupDir}/{$filename}";

        // Perintah mysqldump dengan penanganan khusus untuk Windows/Laragon
        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        
        // Cari mysqldump
        $mysqldumpPath = $this->findMysqldumpPath();
        
        if (!$mysqldumpPath) {
            $this->error('❌ mysqldump not found! Please install mysqldump or add it to PATH.');
            $this->line('💡 For Laragon users: Add C:\laragon\bin\mysql\mysql-8.0\bin to your PATH');
            return Command::FAILURE;
        }

        $this->line("🔧 Using mysqldump: {$mysqldumpPath}");
        $this->line("📦 Backing up database: {$dbName}");
        
        // Bangun command berdasarkan OS
        if ($isWindows) {
            // Windows: gunakan full path dan escaping khusus
            $passwordArg = !empty($dbPass) ? "--password=\"{$dbPass}\"" : '';
            $command = sprintf(
                '"%s" -h %s -P %d -u %s %s %s --result-file="%s" 2>&1',
                $mysqldumpPath,
                escapeshellarg($dbHost),
                $dbPort,
                escapeshellarg($dbUser),
                $passwordArg,
                escapeshellarg($dbName),
                $filepath
            );
        } else {
            // Linux/Mac
            $passwordArg = !empty($dbPass) ? "-p\"{$dbPass}\"" : '';
            $command = sprintf(
                '%s -h %s -P %d -u %s %s %s > "%s" 2>&1',
                $mysqldumpPath,
                escapeshellarg($dbHost),
                $dbPort,
                escapeshellarg($dbUser),
                $passwordArg,
                escapeshellarg($dbName),
                $filepath
            );
        }

        // Debug: tampilkan command (tanpa password)
        $debugCommand = str_replace($dbPass, '*****', $command);
        $this->line("🔍 Command: {$debugCommand}");
        
        // Eksekusi backup
        exec($command, $output, $returnCode);

        if ($returnCode !== 0) {
            $this->error('❌ Backup failed!');
            $this->error('Error: ' . implode("\n", $output));
            
            // Coba fallback dengan artisan dump (jika ada package)
            if (class_exists(\Spatie\DbDumper\Databases\MySql::class)) {
                return $this->fallbackBackup($filepath);
            }
            
            return Command::FAILURE;
        }

        // Validasi file backup
        if (!file_exists($filepath) || filesize($filepath) === 0) {
            $this->error('❌ Backup file is empty or not created!');
            return Command::FAILURE;
        }

        $fileSize = $this->formatBytes(filesize($filepath));
        $this->info("✅ Backup completed: {$filename} ({$fileSize})");

        // Kompress backup (optional)
        if (extension_loaded('zlib')) {
            $this->compressBackup($filepath);
        }

        // Clean old backups
        $this->cleanOldBackups($this->option('keep-days'));

        return Command::SUCCESS;
    }

    /**
     * Cari path mysqldump.
     */
    private function findMysqldumpPath(): string
    {
        $isWindows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
        
        // Coba beberapa lokasi umum
        $locations = [];
        
        if ($isWindows) {
            // Lokasi umum di Windows
            $locations = [
                'mysqldump',
                'C:\laragon\bin\mysql\mysql-8.0\bin\mysqldump.exe',
                'C:\laragon\bin\mysql\mysql-8.0\bin\mysqldump',
                'C:\xampp\mysql\bin\mysqldump.exe',
                'C:\wamp\bin\mysql\mysql8.0.30\bin\mysqldump.exe',
                'C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe',
                'C:\Program Files\MySQL\MySQL Server 5.7\bin\mysqldump.exe',
            ];
        } else {
            // Linux/Mac
            $locations = [
                'mysqldump',
                '/usr/bin/mysqldump',
                '/usr/local/bin/mysqldump',
                '/opt/homebrew/bin/mysqldump',
            ];
        }
        
        foreach ($locations as $location) {
            $result = null;
            exec(sprintf('which %s 2>nul', escapeshellarg($location)), $_, $result);
            if ($result === 0) {
                return $location;
            }
            
            // Cek langsung file exists untuk Windows
            if ($isWindows && file_exists($location)) {
                return $location;
            }
        }
        
        return '';
    }

    /**
     * Fallback backup menggunakan package spatie/db-dumper jika tersedia.
     */
    private function fallbackBackup(string $filepath): int
    {
        try {
            $this->warn('⚠️ Trying fallback backup method...');
            
            \Spatie\DbDumper\Databases\MySql::create()
                ->setDbName(config('database.connections.mysql.database'))
                ->setUserName(config('database.connections.mysql.username'))
                ->setPassword(config('database.connections.mysql.password'))
                ->dumpToFile($filepath);

            $fileSize = $this->formatBytes(filesize($filepath));
            $this->info("✅ Fallback backup completed ({$fileSize})");
            
            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('❌ Fallback backup also failed: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }

    /**
     * Kompress backup file dengan gzip.
     */
    private function compressBackup(string $filepath): void
    {
        $this->line('🗜️ Compressing backup...');
        
        try {
            $gzFilepath = $filepath . '.gz';
            $file = fopen($filepath, 'rb');
            $gz = gzopen($gzFilepath, 'wb9');
            
            while (!feof($file)) {
                gzwrite($gz, fread($file, 1024 * 512));
            }
            
            fclose($file);
            gzclose($gz);
            
            // Hapus file SQL asli, simpan yang .gz saja
            unlink($filepath);
            
            $compressedSize = $this->formatBytes(filesize($gzFilepath));
            $this->info("✅ Compressed to: {$compressedSize}");
        } catch (\Throwable $e) {
            $this->warn("⚠️ Compression failed: {$e->getMessage()}");
        }
    }

    /**
     * Hapus backup lama berdasarkan retention policy.
     */
    private function cleanOldBackups(int $keepDays): void
    {
        $this->line("🧹 Cleaning backups older than {$keepDays} days...");
        
        $backupDir = storage_path('app/backups');
        $files = glob($backupDir . '/backup_*.{sql,sql.gz}', GLOB_BRACE);
        $cutoffTime = now()->subDays($keepDays)->timestamp;
        $deletedCount = 0;

        foreach ($files as $file) {
            if (filemtime($file) < $cutoffTime) {
                unlink($file);
                $deletedCount++;
            }
        }

        if ($deletedCount > 0) {
            $this->info("✅ Deleted {$deletedCount} old backup(s)");
        } else {
            $this->line('ℹ️ No old backups to delete');
        }
    }

    /**
     * Format bytes to human-readable size.
     */
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}
