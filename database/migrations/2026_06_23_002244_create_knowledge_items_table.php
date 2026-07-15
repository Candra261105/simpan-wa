<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('question', 500);
            $table->text('answer');
            $table->string('category', 60)->nullable();
            $table->string('wilayah', 100)->nullable();
            $table->json('source_chat_ids')->nullable();
            $table->unsignedInteger('frequency')->default(1);
            $table->boolean('ai_generated')->default(true);
            $table->boolean('verified')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('category');
            $table->index('wilayah');
            $table->index('frequency');
            $table->fullText(['question', 'answer']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_items');
    }
};
