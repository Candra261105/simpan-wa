<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {


        // HANDOVER LOGS
        Schema::create('handover_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('chat_id');
            $table->uuid('user_id');
            $table->string('contact_number', 30);
            $table->enum('reason', [
                'not_recognized',
                'need_clarification',
                'user_request',
                'frustration',
            ])->default('frustration');
            $table->string('handled_by', 150)->nullable();
            $table->boolean('notified')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('contact_number');
        });

        // ACTIVITY LOGS
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->nullable();
            $table->string('action', 100);
            $table->text('detail')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index('action');
        });

        // FAQ CLUSTERS
        Schema::create('faq_clusters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('question_cluster');
            $table->unsignedInteger('frequency')->default(1);
            $table->json('sample_questions')->nullable();
            $table->timestamp('last_updated')->useCurrent();
            $table->timestamps();

            $table->index(['user_id', 'frequency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_clusters');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('handover_logs');
    }
};
