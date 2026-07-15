<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Hapus session duplikat per wilayah — hanya sisakan satu
        $this->deduplicateSessions();

        // 2. Hapus index existing pada kolom wilayah (jika ada)
        $this->dropExistingWilayahIndex();

        // 3. Tambah unique index pada wilayah
        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->unique('wilayah', 'whatsapp_sessions_wilayah_unique');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->dropUnique('whatsapp_sessions_wilayah_unique');
        });
    }

    private function deduplicateSessions(): void
    {
        $duplicates = DB::table('whatsapp_sessions')
            ->select('wilayah', DB::raw('COUNT(*) as cnt'))
            ->groupBy('wilayah')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicates as $dup) {
            $sessions = DB::table('whatsapp_sessions')
                ->where('wilayah', $dup->wilayah)
                ->orderBy('connected', 'desc')
                ->orderBy('created_at', 'desc')
                ->get();

            $keep = true;
            foreach ($sessions as $s) {
                if ($keep) {
                    $keep = false;
                    continue;
                }
                // Hapus session folder di sidecar jika ada
                $sessionPath = base_path("wa-sidecar/sessions/session-{$s->session_key}");
                if (is_dir($sessionPath)) {
                    $this->rmDirRecursive($sessionPath);
                }
                DB::table('whatsapp_sessions')->where('id', $s->id)->delete();
            }
        }
    }

    private function dropExistingWilayahIndex(): void
    {
        $indexes = DB::select("SHOW INDEX FROM whatsapp_sessions WHERE Column_name = 'wilayah' AND Key_name != 'PRIMARY'");
        foreach ($indexes as $idx) {
            try {
                DB::statement("ALTER TABLE whatsapp_sessions DROP INDEX `{$idx->Key_name}`");
            } catch (\Throwable) {
            }
        }
    }

    private function rmDirRecursive(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = array_diff(scandir($dir), ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->rmDirRecursive($path) : unlink($path);
        }
        rmdir($dir);
    }
};
