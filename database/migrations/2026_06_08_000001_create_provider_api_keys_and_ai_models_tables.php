<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('provider_api_keys')) {
            Schema::create('provider_api_keys', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('provider')->unique();
                $table->string('display_name');
                $table->text('api_key_encrypted');
                $table->string('key_fingerprint')->nullable();
                $table->string('status')->default('active');
                $table->timestamp('last_validated_at')->nullable();
                $table->text('last_error')->nullable();
                $table->uuid('created_by')->nullable();
                $table->timestamps();

                $table->index(['provider', 'status']);
                $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('ai_models')) {
            Schema::create('ai_models', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('provider_api_key_id')->nullable();
                $table->string('provider')->index();
                $table->string('model_id');
                $table->string('name')->nullable();
                $table->unsignedInteger('context_length')->nullable();
                $table->json('metadata')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['provider', 'model_id']);
                $table->index('provider_api_key_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('provider_api_keys');
    }
};
