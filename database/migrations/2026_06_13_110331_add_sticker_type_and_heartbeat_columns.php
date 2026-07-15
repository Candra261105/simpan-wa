<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Menambahkan:
     * 1. 'sticker' ke enum message_type di tabel chats
     * 2. Kolom last_heartbeat di tabel whatsapp_sessions untuk health check
     */
    public function up(): void
    {
        // 1. Tambah 'sticker' ke enum message_type di tabel chats
        DB::statement("ALTER TABLE chats MODIFY COLUMN message_type ENUM('text', 'audio', 'image', 'document', 'video', 'sticker') DEFAULT 'text'");

        // 2. Tambah kolom last_heartbeat di whatsapp_sessions
        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->timestamp('last_heartbeat')->nullable()->after('connected_at');
            
            // Index untuk query yang cek stale sessions
            $table->index('last_heartbeat');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Hapus 'sticker' dari enum message_type
        DB::statement("ALTER TABLE chats MODIFY COLUMN message_type ENUM('text', 'audio', 'image', 'document', 'video') DEFAULT 'text'");

        // 2. Hapus kolom last_heartbeat
        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->dropIndex(['last_heartbeat']);
            $table->dropColumn('last_heartbeat');
        });
    }
};
