<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            if (!Schema::hasIndex('chats', 'chats_wilayah_index')) {
                $table->index('wilayah');
            }
            if (!Schema::hasIndex('chats', 'chats_direction_timestamp_index')) {
                $table->index(['direction', 'timestamp']);
            }
            if (!Schema::hasIndex('chats', 'chats_direction_status_timestamp_index')) {
                $table->index(['direction', 'status', 'timestamp']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            // Gunakan try-catch agar tidak menghentikan proses jika index tidak ditemukan
            try { $table->dropIndex(['wilayah']); } catch (\Exception $e) {}
            try { $table->dropIndex(['direction', 'timestamp']); } catch (\Exception $e) {}
            try { $table->dropIndex(['direction', 'status', 'timestamp']); } catch (\Exception $e) {}
        });
    }
};
