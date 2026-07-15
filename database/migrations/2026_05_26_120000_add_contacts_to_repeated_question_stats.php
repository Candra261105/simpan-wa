<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repeated_question_stats', function (Blueprint $table) {
            $table->string('context_key', 64)->nullable()->after('answer_key');
            $table->unsignedInteger('contact_count')->default(1)->after('hit_count');
            $table->json('contact_numbers')->nullable()->after('contact_count');

            $table->index(['user_id', 'context_key']);
        });
    }

    public function down(): void
    {
        Schema::table('repeated_question_stats', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'context_key']);
            $table->dropColumn(['context_key', 'contact_count', 'contact_numbers']);
        });
    }
};
