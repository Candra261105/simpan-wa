<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // ── AI Chat Sessions (persistent per user) ─────────────────
        if (! Schema::hasTable('ai_chat_sessions')) {
            Schema::create('ai_chat_sessions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('title')->default('Percakapan Baru');
                $table->boolean('is_pinned')->default(false);
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'last_message_at']);
            });
        }

        // ── Upgrade ai_chats ───────────────────────────────────────
        if (Schema::hasTable('ai_chats')) {
            Schema::table('ai_chats', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_chats', 'user_id')) {
                    $table->uuid('user_id')->nullable()->after('id');
                }
                if (! Schema::hasColumn('ai_chats', 'session_uuid')) {
                    $table->uuid('session_uuid')->nullable()->after('session_id');
                }
            });
        }

        // ── WhatsApp: per-user session isolation ─────────────────────
        if (Schema::hasTable('whatsapp_sessions')) {
            // Hapus unique wilayah — banyak user bisa satu wilayah, session per user
            try {
                Schema::table('whatsapp_sessions', function (Blueprint $table) {
                    $table->dropUnique(['wilayah']);
                });
            } catch (\Throwable) {
                // Index mungkin sudah tidak ada
            }

            Schema::table('whatsapp_sessions', function (Blueprint $table) {
                if (! Schema::hasColumn('whatsapp_sessions', 'user_id')) {
                    $table->uuid('user_id')->nullable()->after('id');
                }
            });

            // Buat session per user dari user aktif di setiap wilayah
            if (Schema::hasColumn('whatsapp_sessions', 'wilayah')) {
                $sessions = DB::table('whatsapp_sessions')->get();

                foreach ($sessions as $ws) {
                    $users = DB::table('users')
                        ->where('wilayah', $ws->wilayah)
                        ->where('status', 'aktif')
                        ->whereIn('role', ['admin_provinsi', 'admin_kabkota', 'koordinator_provinsi', 'koordinator_kabkota'])
                        ->get();

                    $isFirst = true;
                    foreach ($users as $user) {
                        $exists = DB::table('whatsapp_sessions')->where('user_id', $user->id)->exists();
                        if ($exists) {
                            continue;
                        }

                        if ($isFirst) {
                            DB::table('whatsapp_sessions')
                                ->where('id', $ws->id)
                                ->update([
                                    'user_id'     => $user->id,
                                    'session_key' => 'wa_user_' . str_replace('-', '', $user->id),
                                ]);
                            $isFirst = false;
                        } else {
                            DB::table('whatsapp_sessions')->insert([
                                'id'           => (string) Str::uuid(),
                                'user_id'      => $user->id,
                                'wilayah'      => $ws->wilayah,
                                'session_key'  => 'wa_user_' . str_replace('-', '', $user->id),
                                'connected'    => false,
                                'wa_number'    => null,
                                'wa_name'      => null,
                                'qr_code'      => null,
                                'connected_at' => null,
                                'created_at'   => now(),
                                'updated_at'   => now(),
                            ]);
                        }
                    }
                }
            }

            // Petugas & user lain tanpa session
            $usersWithout = DB::table('users')
                ->where('status', 'aktif')
                ->whereNotIn('id', function ($q) {
                    $q->select('user_id')->from('whatsapp_sessions')->whereNotNull('user_id');
                })
                ->get();

            foreach ($usersWithout as $user) {
                DB::table('whatsapp_sessions')->insert([
                    'id'           => (string) Str::uuid(),
                    'user_id'      => $user->id,
                    'wilayah'      => $user->wilayah,
                    'session_key'  => 'wa_user_' . str_replace('-', '', $user->id),
                    'connected'    => false,
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            }

            Schema::table('whatsapp_sessions', function (Blueprint $table) {
                if (Schema::hasColumn('whatsapp_sessions', 'user_id')) {
                    try {
                        $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                    } catch (\Throwable) {
                        // FK mungkin sudah ada
                    }
                    $table->unique('user_id');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_sessions');

        if (Schema::hasTable('whatsapp_sessions') && Schema::hasColumn('whatsapp_sessions', 'user_id')) {
            Schema::table('whatsapp_sessions', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
                $table->dropUnique(['user_id']);
                $table->dropColumn('user_id');
            });
        }

        if (Schema::hasTable('ai_chats')) {
            Schema::table('ai_chats', function (Blueprint $table) {
                if (Schema::hasColumn('ai_chats', 'user_id')) {
                    $table->dropColumn('user_id');
                }
                if (Schema::hasColumn('ai_chats', 'session_uuid')) {
                    $table->dropColumn('session_uuid');
                }
            });
        }
    }
};
