<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('repeated_question_stats', function (Blueprint $table) {
            if (!Schema::hasColumn('repeated_question_stats', 'contact_numbers')) {
                $table->json('contact_numbers')->nullable()->after('contact_count');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('repeated_question_stats', function (Blueprint $table) {
            if (Schema::hasColumn('repeated_question_stats', 'contact_numbers')) {
                $table->dropColumn('contact_numbers');
            }
        });
    }
};
