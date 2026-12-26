<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('chat_templates', 'variables')) {
                $table->json('variables')->nullable()->after('keywords');
            }
            if (! Schema::hasColumn('chat_templates', 'sort_order')) {
                $table->integer('sort_order')->default(0)->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('chat_templates', function (Blueprint $table) {
            if (Schema::hasColumn('chat_templates', 'variables')) {
                $table->dropColumn('variables');
            }
            if (Schema::hasColumn('chat_templates', 'sort_order')) {
                $table->dropColumn('sort_order');
            }
        });
    }
};
