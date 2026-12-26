<?php

namespace Tests\Feature;

use App\Console\Commands\DatabaseBackupCommand;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupTest extends TestCase
{
    public function test_backup_roundtrip_to_sql_does_not_access_database(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('test.sql.gz', gzencode('SELECT 42;'));
        $command = new DatabaseBackupCommand;
        (new \ReflectionMethod($command, 'encrypt'))->invoke(
            $command, $disk->path('test.sql.gz'), $disk->path('test.sql.gz.enc')
        );
        $this->artisan('backup:decrypt', [
            'source' => $disk->path('test.sql.gz.enc'), 'destination' => $disk->path('restore.sql'),
        ])->assertSuccessful();
        $this->assertSame('SELECT 42;', $disk->get('restore.sql'));
        $this->artisan('backup:decrypt', [
            'source' => $disk->path('test.sql.gz.enc'), 'destination' => $disk->path('restore.sql'),
        ])->assertFailed();
    }
}
