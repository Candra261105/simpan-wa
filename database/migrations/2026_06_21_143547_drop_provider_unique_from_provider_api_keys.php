<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->dropUnique('provider_api_keys_provider_unique');
        });

        if (Schema::hasTable('ai_models')) {
            try {
                Schema::table('ai_models', function (Blueprint $table) {
                    $table->dropUnique('ai_models_provider_model_id_unique');
                });
            } catch (\Throwable) {
            }

            Schema::table('ai_models', function (Blueprint $table) {
                $table->index(['provider', 'model_id']);
            });
        }

        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->index('provider');
        });
    }

    public function down(): void
    {
        Schema::table('provider_api_keys', function (Blueprint $table) {
            $table->unique('provider');
            $table->dropIndex('provider_api_keys_provider_index');
        });

        if (Schema::hasTable('ai_models')) {
            Schema::table('ai_models', function (Blueprint $table) {
                $table->unique(['provider', 'model_id']);
                $table->dropIndex('ai_models_provider_model_id_index');
            });
        }
    }
};
