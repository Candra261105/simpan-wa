<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Enum lama tidak cocok dengan kode (requested, dissatisfaction, dll)
        DB::statement('ALTER TABLE handover_logs MODIFY reason VARCHAR(50) NOT NULL DEFAULT "user_request"');

        Schema::create('repeated_question_stats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('question_key', 64);
            $table->string('answer_key', 64);
            $table->text('question_sample');
            $table->text('answer_sample');
            $table->unsignedInteger('hit_count')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'question_key', 'answer_key'], 'rq_user_q_a_unique');
            $table->index(['user_id', 'hit_count']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repeated_question_stats');

        DB::statement("ALTER TABLE handover_logs MODIFY reason ENUM(
            'not_recognized',
            'need_clarification',
            'user_request',
            'frustration'
        ) NOT NULL DEFAULT 'frustration'");
    }
};
