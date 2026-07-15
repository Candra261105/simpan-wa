<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->json('metadata')->nullable()->after('ai_summary');
            $table->string('intent_category', 60)->nullable()->after('metadata');
            $table->string('urgency_level', 20)->nullable()->after('intent_category');
            $table->json('topic_tags')->nullable()->after('urgency_level');
            $table->json('extracted_entities')->nullable()->after('topic_tags');

            $table->index('intent_category');
            $table->index('urgency_level');
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->dropColumn(['metadata', 'intent_category', 'urgency_level', 'topic_tags', 'extracted_entities']);
        });
    }
};
