<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations - Add performance indexes to optimize query speed.
     */
    public function up(): void
    {
        // Chats table - Most critical for performance
        $this->addIndexIfNotExists('chats', [
            [['user_id', 'direction', 'timestamp'], 'idx_chats_user_dir_time'],
            [['wilayah', 'direction', 'timestamp'], 'idx_chats_wilayah_dir_time'],
            [['is_auto_replied', 'timestamp'], 'idx_chats_auto_replied_time'],
            [['contact_number', 'direction'], 'idx_chats_contact_dir'],
        ]);

        // Repeated question stats  
        $this->addIndexIfNotExists('repeated_question_stats', [
            ['hit_count', 'idx_rqs_hit_count'],
            [['user_id', 'hit_count'], 'idx_rqs_user_hit'],
        ]);

        // FAQ clusters
        $this->addIndexIfNotExists('faq_clusters', [
            [['user_id', 'frequency'], 'idx_faq_user_freq'],
        ]);

        // Handover logs
        $this->addIndexIfNotExists('handover_logs', [
            [['user_id', 'created_at'], 'idx_handover_user_created'],
        ]);

        // Activity logs
        if (Schema::hasTable('activity_logs')) {
            $this->addIndexIfNotExists('activity_logs', [
                [['user_id', 'created_at'], 'idx_activity_user_created'],
            ]);
        }

        // User login logs
        if (Schema::hasTable('user_login_logs')) {
            $this->addIndexIfNotExists('user_login_logs', [
                [['user_id', 'created_at'], 'idx_login_user_created'],
            ]);
        }

        echo "\n✅ Performance indexes added successfully!\n";
    }

    /**
     * Helper function to add index only if it doesn't exist
     */
    private function addIndexIfNotExists(string $table, array $indexes): void
    {
        foreach ($indexes as [$columns, $indexName]) {
            // Check if all columns exist
            $allColumnsExist = true;
            $cols = is_array($columns) ? $columns : [$columns];
            
            foreach ($cols as $col) {
                if (!Schema::hasColumn($table, $col)) {
                    echo "⏭️  Skipped: {$indexName} (column '{$col}' doesn't exist in {$table})\n";
                    $allColumnsExist = false;
                    break;
                }
            }
            
            if (!$allColumnsExist) continue;
            
            if (!$this->indexExists($table, $indexName)) {
                Schema::table($table, function ($t) use ($columns, $indexName) {
                    $t->index($columns, $indexName);
                });
                echo "✅ Added: {$indexName} on {$table}\n";
            } else {
                echo "⏭️  Exists: {$indexName} on {$table}\n";
            }
        }
    }

    /**
     * Check if index exists
     */
    private function indexExists(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        $database = $connection->getDatabaseName();
        
        $indexes = DB::select("
            SELECT DISTINCT INDEX_NAME 
            FROM INFORMATION_SCHEMA.STATISTICS 
            WHERE TABLE_SCHEMA = ? 
            AND TABLE_NAME = ? 
            AND INDEX_NAME = ?
        ", [$database, $table, $indexName]);
        
        return count($indexes) > 0;
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->dropIndexIfExists('chats', [
            'idx_chats_user_dir_time',
            'idx_chats_wilayah_dir_time',
            'idx_chats_auto_replied_time',
            'idx_chats_contact_dir',
        ]);

        $this->dropIndexIfExists('repeated_question_stats', [
            'idx_rqs_hit_count',
            'idx_rqs_user_hit',
        ]);

        $this->dropIndexIfExists('faq_clusters', [
            'idx_faq_user_freq',
        ]);

        $this->dropIndexIfExists('handover_logs', [
            'idx_handover_user_created',
        ]);

        if (Schema::hasTable('activity_logs')) {
            $this->dropIndexIfExists('activity_logs', [
                'idx_activity_user_created',
            ]);
        }

        if (Schema::hasTable('user_login_logs')) {
            $this->dropIndexIfExists('user_login_logs', [
                'idx_login_user_created',
            ]);
        }
    }

    /**
     * Helper function to drop index only if it exists
     */
    private function dropIndexIfExists(string $table, array $indexNames): void
    {
        foreach ($indexNames as $indexName) {
            if ($this->indexExists($table, $indexName)) {
                Schema::table($table, function ($table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            }
        }
    }
};
