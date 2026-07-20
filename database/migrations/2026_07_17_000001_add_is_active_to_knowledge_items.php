<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            if (!Schema::hasColumn('knowledge_items', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('verified');
                $table->index('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
