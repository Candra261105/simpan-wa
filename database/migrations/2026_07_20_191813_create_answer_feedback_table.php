<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('answer_feedback')) {
            return;
        }

        Schema::create('answer_feedback', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('chat_id')->nullable()->index();
            $table->uuid('answer_chat_id')->nullable()->index();
            $table->uuid('knowledge_item_id')->nullable();
            $table->string('skill_used', 60);
            $table->text('question');
            $table->text('answer');
            $table->boolean('was_helpful')->nullable();
            $table->boolean('auto_detected')->default(false);
            $table->string('detection_method', 60)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('skill_used');
            $table->index('was_helpful');
            $table->index(['skill_used', 'was_helpful']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answer_feedback');
    }
};
