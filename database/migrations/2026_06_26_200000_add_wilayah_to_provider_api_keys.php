<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->string('wilayah', 100)->nullable()->after('user_id');
            $table->index('wilayah');
        });

        // Backfill existing keys with wilayah from their user
        DB::statement("
            UPDATE provider_api_keys k
            JOIN users u ON u.id = k.user_id
            SET k.wilayah = u.wilayah
            WHERE k.wilayah IS NULL AND u.wilayah IS NOT NULL
        ");
    }

    public function down(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->dropIndex(['wilayah']);
            $table->dropColumn('wilayah');
        });
    }
};
