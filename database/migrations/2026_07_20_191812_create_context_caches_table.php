<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('context_caches')) {
            return;
        }

        Schema::create('context_caches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('question_hash', 32)->index();
            $table->text('question_sample');
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('location', 100)->nullable();
            $table->json('topics')->nullable();
            $table->string('intent', 60)->nullable();
            $table->string('wilayah', 100)->nullable();
            $table->json('matched_answer_ids')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedInteger('frequency')->default(1);
            $table->timestamps();

            $table->index('location');
            $table->index('wilayah');
            $table->index(['year', 'wilayah']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('context_caches');
    }
};
