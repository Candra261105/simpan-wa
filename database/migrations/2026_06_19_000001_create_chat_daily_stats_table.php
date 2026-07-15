<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('stat_date');
            $table->uuid('user_id')->nullable();
            $table->string('wilayah')->nullable();
            $table->string('region_code', 20)->nullable();
            $table->string('direction', 20)->default('inbound');
            $table->unsignedInteger('total_messages')->default(0);
            $table->unsignedInteger('unique_contacts')->default(0);
            $table->unsignedInteger('auto_replies')->default(0);
            $table->unsignedInteger('voice_messages')->default(0);
            $table->unsignedInteger('voice_answers')->default(0);
            $table->unsignedInteger('total_voice_duration_seconds')->default(0);
            $table->unsignedInteger('sentiment_positif')->default(0);
            $table->unsignedInteger('sentiment_netral')->default(0);
            $table->unsignedInteger('sentiment_negatif')->default(0);
            $table->unsignedInteger('status_terjawab')->default(0);
            $table->unsignedInteger('status_dalam_proses')->default(0);
            $table->unsignedInteger('status_dialihkan')->default(0);
            $table->unsignedBigInteger('total_response_time_seconds')->default(0);
            $table->unsignedInteger('response_time_count')->default(0);
            $table->unsignedInteger('fastest_response_time_seconds')->nullable();
            $table->unsignedInteger('slowest_response_time_seconds')->nullable();
            $table->timestamps();

            $table->unique(['stat_date', 'user_id', 'direction'], 'chat_daily_user_direction_unique');
            $table->index(['wilayah', 'stat_date'], 'chat_daily_wilayah_date_index');
            $table->index(['stat_date', 'direction'], 'chat_daily_date_direction_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_daily_stats');
    }
};
