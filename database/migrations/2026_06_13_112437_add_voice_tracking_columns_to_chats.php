<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Menambahkan tracking untuk voice messages:
     * - is_voice_question: Apakah ini pertanyaan voice (audio)
     * - is_voice_answer: Apakah ini jawaban voice (TTS)
     * - tts_audio_path: Path file audio TTS
     * - audio_duration_seconds: Durasi audio dalam detik
     */
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->boolean('is_voice_question')->default(false)->after('is_auto_replied');
            $table->boolean('is_voice_answer')->default(false)->after('is_voice_question');
            $table->string('tts_audio_path')->nullable()->after('media_path');
            $table->integer('audio_duration_seconds')->nullable()->after('tts_audio_path');
            
            // Index untuk query voice statistics
            $table->index('is_voice_question');
            $table->index('is_voice_answer');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->dropIndex(['is_voice_question']);
            $table->dropIndex(['is_voice_answer']);
            $table->dropColumn(['is_voice_question', 'is_voice_answer', 'tts_audio_path', 'audio_duration_seconds']);
        });
    }
};
