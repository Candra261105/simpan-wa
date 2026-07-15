<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            if (!Schema::hasIndex('chats', 'chats_thread_fast_index')) {
                $table->index(['wilayah', 'contact_number', 'timestamp'], 'chats_thread_fast_index');
            }
            if (!Schema::hasIndex('chats', 'chats_replies_index')) {
                $table->index('replied_to_id', 'chats_replies_index');
            }
            if (!Schema::hasIndex('chats', 'chats_contact_agg_index')) {
                $table->index(['contact_number', 'direction'], 'chats_contact_agg_index');
            }
        });

        Schema::table('handover_logs', function (Blueprint $table) {
            if (!Schema::hasIndex('handover_logs', 'handover_perf_index')) {
                $table->index(['user_id', 'created_at'], 'handover_perf_index');
            }
        });

        Schema::table('faq_clusters', function (Blueprint $table) {
            if (!Schema::hasIndex('faq_clusters', 'faq_perf_index')) {
                $table->index(['user_id', 'frequency'], 'faq_perf_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            try { $table->dropIndex('chats_thread_fast_index'); } catch (\Exception $e) {}
            try { $table->dropIndex('chats_replies_index'); } catch (\Exception $e) {}
            try { $table->dropIndex('chats_contact_agg_index'); } catch (\Exception $e) {}
        });

        Schema::table('handover_logs', function (Blueprint $table) {
            try { $table->dropIndex('handover_perf_index'); } catch (\Exception $e) {}
        });

        Schema::table('faq_clusters', function (Blueprint $table) {
            try { $table->dropIndex('faq_perf_index'); } catch (\Exception $e) {}
        });
    }
};
