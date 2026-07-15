<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_tags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('chat_id');
            $table->foreign('chat_id')->references('id')->on('chats')->cascadeOnDelete();
            $table->string('tag_type', 40);
            $table->string('tag_value', 100);
            $table->decimal('confidence', 4, 3)->nullable();
            $table->boolean('ai_generated')->default(true);
            $table->timestamps();

            $table->index(['chat_id', 'tag_type']);
            $table->index(['tag_type', 'tag_value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_tags');
    }
};
