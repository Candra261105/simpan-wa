<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            // Response time in seconds between inbound message and first outbound reply
            $table->unsignedInteger('response_time_seconds')->nullable()->after('status');
            
            // Mark if this is the first outbound reply in the conversation thread
            $table->boolean('is_first_reply')->default(false)->after('response_time_seconds');
            
            // Timestamp when the first reply was sent
            $table->timestamp('replied_at')->nullable()->after('is_first_reply');
            
            // Index for response time queries
            $table->index(['direction', 'response_time_seconds']);
            $table->index(['user_id', 'direction', 'is_first_reply']);
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->dropIndex(['direction', 'response_time_seconds']);
            $table->dropIndex(['user_id', 'direction', 'is_first_reply']);
            $table->dropColumn(['response_time_seconds', 'is_first_reply', 'replied_at']);
        });
    }
};
