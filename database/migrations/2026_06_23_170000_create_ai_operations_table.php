<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_operations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('user_id', 36);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('type', 30); // chatbot, analysis, clustering, enrichment, sentiment, faq, suggestion
            $table->string('status', 20)->default('pending'); // pending, running, completed, failed
            $table->unsignedTinyInteger('progress')->default(0)->comment('0-100');
            $table->json('input_data')->nullable();
            $table->json('output_data')->nullable();
            $table->text('error_message')->nullable();
            $table->string('provider_used', 50)->nullable();
            $table->string('model_used', 100)->nullable();
            $table->string('source', 60)->nullable()->comment('feature/controller name');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_operations');
    }
};
