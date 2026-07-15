<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('contact_number', 30);
            $table->string('contact_name', 150)->nullable();
            $table->longText('message');
            $table->enum('direction', ['inbound', 'outbound'])->default('inbound');
            $table->enum('status', ['unread', 'read', 'replied', 'forwarded'])->default('unread');
            $table->string('wilayah', 100)->nullable();
            $table->string('screenshot_path')->nullable();
            $table->boolean('is_auto_replied')->default(false);
            $table->tinyInteger('frustration_count')->default(0)->unsigned();
            $table->enum('sentiment', ['positif', 'netral', 'negatif'])->default('netral');
            $table->enum('message_type', ['text', 'audio', 'image', 'document', 'video'])->default('text');
            $table->string('media_path')->nullable();
            $table->text('transcription')->nullable();
            $table->text('ai_summary')->nullable();
            $table->boolean('needs_voice_reply')->default(false);
            $table->timestamp('timestamp');
            $table->timestamps();

            $table->index(['user_id', 'direction', 'status']);
            $table->index(['user_id', 'timestamp']);
            $table->index(['contact_number', 'user_id']);
            $table->index(['timestamp', 'direction']);
            $table->index('message_type');
            $table->index('sentiment');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chats');
    }
};
