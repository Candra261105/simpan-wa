<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->integer('response_time_ms')->nullable()->after('last_checked_at')
                ->comment('Response time in milliseconds from last health/test check');
        });
    }

    public function down(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->dropColumn('response_time_ms');
        });
    }
};
