<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->bigInteger('monthly_token_limit')->nullable()->after('preferred_model');
            $table->bigInteger('tokens_used')->default(0)->after('monthly_token_limit');
        });
    }

    public function down(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->dropColumn(['tokens_used', 'monthly_token_limit']);
        });
    }
};
