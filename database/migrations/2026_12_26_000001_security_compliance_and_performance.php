<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fondasi keamanan, kepatuhan UU PDP, dan kinerja (Batch 1):
 * - Soft delete (B5)
 * - Kolom prioritas / eskalasi / penugasan chat (F4, F5, G)
 * - Audit akses PII (A3)
 * - Template: tipe, tombol interaktif, sumber FAQ (E3, E4)
 * - Template usage log (E5)
 * - Knowledge item: confidence, status, versi (D3, D6)
 * - Catatan internal & ringkasan percakapan (G, F6)
 * - Versi FAQ / knowledge (D6)
 * - Event status WhatsApp (C5, C6)
 * - Index tambahan (B4)
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Chats ─────────────────────────────────────────────────────────────
        Schema::table('chats', function (Blueprint $table) {
            if (! Schema::hasColumn('chats', 'priority')) {
                $table->string('priority', 20)->default('normal')->after('status');
            }
            if (! Schema::hasColumn('chats', 'needs_human')) {
                $table->boolean('needs_human')->default(false)->after('priority');
            }
            if (! Schema::hasColumn('chats', 'assigned_to')) {
                $table->uuid('assigned_to')->nullable()->after('needs_human');
            }
            if (! Schema::hasColumn('chats', 'escalated_at')) {
                $table->timestamp('escalated_at')->nullable()->after('assigned_to');
            }
            if (! Schema::hasColumn('chats', 'deleted_at')) {
                $table->softDeletes();
            }
            if (! Schema::hasColumn('chats', 'message_hash')) {
                $table->string('message_hash', 64)->nullable()->after('message');
            }
        });

        // A2 — kolom PII harus cukup panjang untuk ciphertext.
        // contact_number tetap VARCHAR agar index tetap valid (ciphertext deterministik ±90 karakter).
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE chats MODIFY contact_number VARCHAR(255) NOT NULL');
            DB::statement('ALTER TABLE chats MODIFY contact_name TEXT NULL');
        }

        // ── Users & templates: soft delete ───────────────────────────────────
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        $this->addIndex('chats', ['status'], 'chats_status_index');
        $this->addIndex('chats', ['created_at'], 'chats_created_at_index');
        $this->addIndex('chats', ['contact_number'], 'chats_contact_number_index');
        $this->addIndex('chats', ['message_hash'], 'chats_message_hash_index');
        $this->addIndex('chats', ['priority'], 'chats_priority_index');
        $this->addIndex('chats', ['needs_human'], 'chats_needs_human_index');
        $this->addIndex('chats', ['assigned_to'], 'chats_assigned_to_index');
        $this->addIndex('users', ['wilayah'], 'users_wilayah_index');
        $this->addIndex('users', ['deleted_at'], 'users_deleted_at_index');

        Schema::table('chat_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('chat_templates', 'wilayah')) {
                $table->string('wilayah', 100)->nullable()->index();
            }
            if (! Schema::hasColumn('chat_templates', 'deleted_at')) {
                $table->softDeletes();
            }
            if (! Schema::hasColumn('chat_templates', 'type')) {
                $table->string('type', 20)->default('text')->after('content');
            }
            if (! Schema::hasColumn('chat_templates', 'buttons')) {
                $table->json('buttons')->nullable()->after('type');
            }
            if (! Schema::hasColumn('chat_templates', 'source')) {
                $table->string('source', 40)->nullable()->after('variables');
            }
            if (! Schema::hasColumn('chat_templates', 'source_id')) {
                $table->string('source_id', 64)->nullable()->after('source');
            }
        });

        // ── Knowledge items & FAQ ────────────────────────────────────────────
        Schema::table('knowledge_items', function (Blueprint $table) {
            if (! Schema::hasColumn('knowledge_items', 'deleted_at')) {
                $table->softDeletes();
            }
            if (! Schema::hasColumn('knowledge_items', 'confidence')) {
                $table->decimal('confidence', 4, 3)->nullable()->after('verified');
            }
            if (! Schema::hasColumn('knowledge_items', 'status')) {
                $table->string('status', 20)->default('published')->after('confidence');
            }
            if (! Schema::hasColumn('knowledge_items', 'version')) {
                $table->unsignedInteger('version')->default(1)->after('status');
            }
        });

        Schema::table('faq_clusters', function (Blueprint $table) {
            if (! Schema::hasColumn('faq_clusters', 'confidence')) {
                $table->decimal('confidence', 4, 3)->nullable()->after('frequency');
            }
            if (! Schema::hasColumn('faq_clusters', 'suggested_answer')) {
                $table->text('suggested_answer')->nullable()->after('confidence');
            }
        });

        // ── WhatsApp session status events ───────────────────────────────────
        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_sessions', 'last_status_event')) {
                $table->string('last_status_event', 40)->nullable();
            }
            if (! Schema::hasColumn('whatsapp_sessions', 'last_status_at')) {
                $table->timestamp('last_status_at')->nullable();
            }
        });

        // ── Audit akses PII (A3) ─────────────────────────────────────────────
        if (! Schema::hasTable('pii_access_logs')) {
            Schema::create('pii_access_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->uuid('user_id')->nullable();
                $table->uuid('chat_id')->nullable();
                $table->string('contact_number_masked', 40)->nullable();
                $table->string('action', 60);
                $table->json('context')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'created_at']);
                $table->index(['chat_id']);
                $table->index(['action', 'created_at']);
                $table->index(['created_at']);
            });
        }

        // ── Riwayat penggunaan template (E5) ─────────────────────────────────
        if (! Schema::hasTable('template_usages')) {
            Schema::create('template_usages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('template_id');
                $table->uuid('user_id')->nullable();
                $table->uuid('chat_id')->nullable();
                $table->string('contact_number', 255)->nullable();
                $table->text('variables')->nullable();
                $table->timestamp('used_at')->useCurrent();

                $table->index(['template_id', 'used_at']);
                $table->index(['user_id', 'used_at']);
            });
        }

        // ── Catatan internal (G) ─────────────────────────────────────────────
        if (! Schema::hasTable('chat_notes')) {
            Schema::create('chat_notes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('chat_id')->nullable();
                $table->string('wilayah', 100)->nullable();
                $table->string('contact_number', 255)->nullable();
                $table->uuid('user_id');
                $table->text('body');
                $table->timestamps();

                $table->index(['wilayah', 'contact_number']);
                $table->index(['chat_id']);
            });
        }

        // ── Ringkasan percakapan otomatis (F6) ───────────────────────────────
        if (! Schema::hasTable('conversation_summaries')) {
            Schema::create('conversation_summaries', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('wilayah', 100);
                $table->string('contact_number', 255);
                $table->text('contact_name')->nullable();
                $table->text('summary');
                $table->string('sentiment', 20)->nullable();
                $table->string('priority', 20)->default('normal');
                $table->unsignedInteger('message_count')->default(0);
                $table->timestamp('generated_at')->nullable();
                $table->timestamps();

                $table->unique(['wilayah', 'contact_number'], 'conv_summary_unique');
            });
        }

        // ── Blind index pencarian teks terenkripsi (A2) ──────────────────────
        if (! Schema::hasTable('chat_search_tokens')) {
            Schema::create('chat_search_tokens', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->uuid('chat_id');
                $table->string('token', 64);
                $table->timestamp('created_at')->nullable();

                $table->unique(['chat_id', 'token'], 'chat_search_tokens_unique');
                $table->index(['token', 'chat_id'], 'chat_search_tokens_token_idx');
            });
        }

        // ── Versi FAQ / knowledge (D6) ───────────────────────────────────────
        if (! Schema::hasTable('faq_versions')) {
            Schema::create('faq_versions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('knowledge_item_id')->nullable();
                $table->text('question');
                $table->text('answer');
                $table->string('category', 60)->nullable();
                $table->string('wilayah', 100)->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->string('status', 20)->default('draft'); // draft | review | published | archived
                $table->decimal('confidence', 4, 3)->nullable();
                $table->text('change_note')->nullable();
                $table->uuid('created_by')->nullable();
                $table->uuid('reviewed_by')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->index(['knowledge_item_id', 'version']);
                $table->index(['status', 'updated_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_search_tokens');
        Schema::dropIfExists('faq_versions');
        Schema::dropIfExists('conversation_summaries');
        Schema::dropIfExists('chat_notes');
        Schema::dropIfExists('template_usages');
        Schema::dropIfExists('pii_access_logs');

        foreach ([
            ['chats', 'chats_status_index'],
            ['chats', 'chats_created_at_index'],
            ['chats', 'chats_contact_number_index'],
            ['chats', 'chats_message_hash_index'],
            ['chats', 'chats_priority_index'],
            ['chats', 'chats_needs_human_index'],
            ['chats', 'chats_assigned_to_index'],
            ['users', 'users_wilayah_index'],
            ['users', 'users_deleted_at_index'],
        ] as [$table, $index]) {
            $this->dropIndex($table, $index);
        }

        Schema::table('whatsapp_sessions', function (Blueprint $table) {
            foreach (['last_status_event', 'last_status_at'] as $col) {
                if (Schema::hasColumn('whatsapp_sessions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('faq_clusters', function (Blueprint $table) {
            foreach (['confidence', 'suggested_answer'] as $col) {
                if (Schema::hasColumn('faq_clusters', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('knowledge_items', function (Blueprint $table) {
            foreach (['deleted_at', 'confidence', 'status', 'version'] as $col) {
                if (Schema::hasColumn('knowledge_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('chat_templates', function (Blueprint $table) {
            foreach (['deleted_at', 'type', 'buttons', 'source', 'source_id', 'wilayah'] as $col) {
                if (Schema::hasColumn('chat_templates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('chats', function (Blueprint $table) {
            foreach (['priority', 'needs_human', 'assigned_to', 'escalated_at', 'deleted_at', 'message_hash'] as $col) {
                if (Schema::hasColumn('chats', $col)) {
                    if ($col === 'deleted_at') {
                        $table->dropSoftDeletes();
                    } else {
                        $table->dropColumn($col);
                    }
                }
            }
        });
    }

    private function addIndex(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return;
            }
        }

        if (! Schema::hasIndex($table, $name)) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                $blueprint->index($columns, $name);
            });
        }
    }

    private function dropIndex(string $table, string $name): void
    {
        if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
        }
    }
};
