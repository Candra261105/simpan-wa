<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            // ID chat yang di-reply (untuk tracking thread)
            $table->uuid('replied_to_id')->nullable()->after('wa_message_id');
            
            // Index untuk query cepat
            $table->index('replied_to_id');
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->dropIndex(['replied_to_id']);
            $table->dropColumn('replied_to_id');
        });
    }
};
