<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── KASUS 1: Tabel sudah pakai schema BARU (wilayah ada, user_id tidak ada) ──
        // Tidak perlu konversi data, langsung keluar.
        if (Schema::hasColumn('whatsapp_sessions', 'wilayah') &&
            ! Schema::hasColumn('whatsapp_sessions', 'user_id')) {
            return;
        }

        // ── KASUS 2: Tabel masih pakai schema LAMA (user_id ada, wilayah belum ada) ──
        // Lakukan konversi data lama → baru.
        if (Schema::hasColumn('whatsapp_sessions', 'user_id')) {

            // Step 1: Tambah kolom wilayah (nullable dulu)
            if (! Schema::hasColumn('whatsapp_sessions', 'wilayah')) {
                Schema::table('whatsapp_sessions', function (Blueprint $table) {
                    $table->string('wilayah')->nullable()->after('id');
                });
            }

            // Step 2: Isi wilayah dari user pemilik session lama
            DB::statement("
                UPDATE whatsapp_sessions ws
                JOIN users u ON u.id = ws.user_id
                SET ws.wilayah = u.wilayah
                WHERE ws.wilayah IS NULL
            ");

            // Step 3: Hapus duplikat — per wilayah simpan yang paling baik
            // (connected=1 diprioritaskan, lalu updated_at terbaru)
            DB::statement("
                DELETE ws1 FROM whatsapp_sessions ws1
                INNER JOIN whatsapp_sessions ws2
                    ON ws1.wilayah = ws2.wilayah
                    AND ws1.id != ws2.id
                    AND (
                        ws1.connected < ws2.connected
                        OR (ws1.connected = ws2.connected AND ws1.updated_at < ws2.updated_at)
                    )
            ");

            // Step 4: Drop foreign key dan kolom user_id
            Schema::table('whatsapp_sessions', function (Blueprint $table) {
                // Drop foreign key jika ada
                $fks = DB::select("
                    SELECT CONSTRAINT_NAME
                    FROM information_schema.TABLE_CONSTRAINTS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND TABLE_NAME = 'whatsapp_sessions'
                      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
                ");
                foreach ($fks as $fk) {
                    $table->dropForeign($fk->CONSTRAINT_NAME);
                }

                // Drop unique index user_id jika ada
                $indexes = DB::select("SHOW INDEX FROM whatsapp_sessions WHERE Key_name = 'whatsapp_sessions_user_id_unique'");
                if (count($indexes) > 0) {
                    $table->dropUnique(['user_id']);
                }

                $table->dropColumn('user_id');
            });

            // Step 5: Jadikan wilayah NOT NULL dan UNIQUE
            Schema::table('whatsapp_sessions', function (Blueprint $table) {
                $table->string('wilayah')->nullable(false)->change();
                $table->unique('wilayah');
                $table->index(['wilayah', 'connected']);
            });
        }

        // ── KASUS 3: Tabel belum ada sama sekali ──
        // Tidak perlu melakukan apapun — migration create_whatsapp_sessions_table
        // sudah membuat tabel dengan schema baru yang benar.
    }

    public function down(): void
    {
        if (Schema::hasColumn('whatsapp_sessions', 'wilayah') &&
            ! Schema::hasColumn('whatsapp_sessions', 'user_id')) {

            Schema::table('whatsapp_sessions', function (Blueprint $table) {
                // Hapus constraint wilayah
                $indexes = DB::select("SHOW INDEX FROM whatsapp_sessions WHERE Key_name = 'whatsapp_sessions_wilayah_unique'");
                if (count($indexes) > 0) {
                    $table->dropUnique(['wilayah']);
                }

                $existing = DB::select("SHOW INDEX FROM whatsapp_sessions WHERE Key_name = 'whatsapp_sessions_wilayah_connected_index'");
                if (count($existing) > 0) {
                    $table->dropIndex(['wilayah', 'connected']);
                }

                $table->dropColumn('wilayah');

                // Kembalikan user_id (data tidak bisa dikembalikan otomatis)
                $table->uuid('user_id')->nullable()->after('id');
            });
        }
    }
};
