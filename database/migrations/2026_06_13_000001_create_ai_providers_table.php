<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Create ai_providers table
        if (! Schema::hasTable('ai_providers')) {
            Schema::create('ai_providers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('type')->default('cloud'); // cloud, local, etc
                $table->string('base_url')->nullable();
                $table->boolean('is_active')->default(true);
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['slug', 'is_active']);
            });
        }

        // Add ai_provider_id to provider_api_keys if not exists
        if (Schema::hasTable('provider_api_keys') && ! Schema::hasColumn('provider_api_keys', 'ai_provider_id')) {
            Schema::table('provider_api_keys', function (Blueprint $table) {
                $table->unsignedBigInteger('ai_provider_id')->nullable()->after('id');
                $table->uuid('user_id')->nullable()->after('ai_provider_id');
                $table->string('label')->nullable()->after('display_name');
                $table->text('encrypted_key')->nullable()->after('api_key_encrypted');
                $table->string('preferred_model')->nullable();
                $table->unsignedTinyInteger('priority')->default(1);
                $table->boolean('is_active')->default(true);
                $table->string('status')->default('pending')->change();
                $table->text('status_message')->nullable();
                $table->timestamp('last_checked_at')->nullable();

                $table->foreign('ai_provider_id')->references('id')->on('ai_providers')->nullOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Remove foreign keys first
        if (Schema::hasTable('provider_api_keys')) {
            Schema::table('provider_api_keys', function (Blueprint $table) {
                $table->dropForeign(['ai_provider_id']);
                $table->dropForeign(['user_id']);
                $table->dropColumn([
                    'ai_provider_id',
                    'user_id',
                    'label',
                    'encrypted_key',
                    'preferred_model',
                    'priority',
                    'is_active',
                    'status_message',
                    'last_checked_at',
                ]);
            });
        }

        Schema::dropIfExists('ai_providers');
    }
};

