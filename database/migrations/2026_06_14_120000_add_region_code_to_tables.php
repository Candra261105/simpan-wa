<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add region_code to users table
        Schema::table('users', function (Blueprint $table) {
            $table->string('region_code', 10)->nullable()->after('wilayah');
            $table->index('region_code');
        });

        // Add region_code to whatsapp_sessions table
        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->string('region_code', 10)->nullable()->after('wilayah');
            $table->index('region_code');
        });

        // Add region_code to chats table
        Schema::table('chats', function (Blueprint $table) {
            $table->string('region_code', 10)->nullable()->after('wilayah');
            $table->index('region_code');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['region_code']);
            $table->dropColumn('region_code');
        });

        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            $table->dropIndex(['region_code']);
            $table->dropColumn('region_code');
        });

        Schema::table('chats', function (Blueprint $table) {
            $table->dropIndex(['region_code']);
            $table->dropColumn('region_code');
        });
    }
};
