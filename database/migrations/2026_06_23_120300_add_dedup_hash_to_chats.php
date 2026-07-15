<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->string('dedup_hash', 64)->nullable()->after('wa_message_id');
            $table->unique('dedup_hash');
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->dropUnique(['dedup_hash']);
            $table->dropColumn('dedup_hash');
        });
    }
};
