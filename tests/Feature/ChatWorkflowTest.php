<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackUserActivity;
use App\Jobs\ExportConversationPdfJob;
use App\Models\Chat;
use App\Models\ChatNote;
use App\Models\ConversationSummary;
use App\Models\KnowledgeItem;
use App\Models\User;
use App\Services\AI\AIFailoverService;
use App\Services\PiiAuditService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(TrackUserActivity::class);
        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['nama', 'username', 'password', 'role', 'level', 'wilayah', 'status'] as $c) {
                $t->string($c)->nullable();
            }
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('chats', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['contact_number', 'contact_name', 'message', 'transcription', 'ai_summary'] as $c) {
                $t->text($c)->nullable();
            }
            foreach (['wilayah', 'direction', 'priority', 'status', 'sentiment', 'message_hash', 'assigned_to'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['message_type', 'screenshot_path', 'media_path', 'tts_audio_path', 'user_id', 'replied_to_id', 'wa_message_id', 'dedup_hash', 'region_code'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('is_auto_replied')->default(false);
            $t->timestamp('replied_at')->nullable();
            $t->integer('response_time_seconds')->nullable();
            $t->boolean('needs_human')->default(false);
            $t->timestamp('timestamp')->nullable();
            $t->timestamp('escalated_at')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('chat_search_tokens', function (Blueprint $t) {
            $t->uuid('chat_id');
            $t->string('token', 64);
            $t->timestamp('created_at')->nullable();
            $t->unique(['chat_id', 'token']);
        });
        Schema::create('chat_notes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['chat_id', 'wilayah', 'contact_number', 'user_id', 'body'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('conversation_summaries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['wilayah', 'contact_number', 'contact_name', 'summary', 'sentiment', 'priority'] as $c) {
                $t->text($c)->nullable();
            }
            $t->integer('message_count')->default(0);
            $t->timestamp('generated_at')->nullable();
            $t->timestamps();
        });
        Schema::create('pii_access_logs', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'chat_id', 'contact_number_masked', 'action', 'context', 'ip_address', 'user_agent'] as $c) {
                $t->text($c)->nullable();
            }
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('knowledge_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['question', 'answer', 'category', 'wilayah', 'status'] as $c) {
                $t->text($c)->nullable();
            }
            $t->float('confidence')->nullable();
            $t->integer('version')->default(1);
            $t->integer('frequency')->default(1);
            $t->boolean('is_active')->default(true);
            $t->boolean('verified')->default(false);
            $t->boolean('ai_generated')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('faq_versions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            foreach (['knowledge_item_id', 'question', 'answer', 'category', 'wilayah', 'status', 'change_note', 'created_by', 'reviewed_by'] as $c) {
                $t->text($c)->nullable();
            }
            $t->float('confidence')->nullable();
            $t->integer('version')->default(1);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
    }

    private function operator(string $wilayah = 'Bangka'): User
    {
        return User::create(['nama' => 'Petugas', 'role' => 'admin_kabkota', 'level' => 'kabkota',
            'wilayah' => $wilayah, 'status' => 'aktif']);
    }

    private function chat(array $attributes = []): Chat
    {
        return Chat::create(array_merge(['contact_number' => '6281234567890', 'contact_name' => 'Budi',
            'message' => 'Permintaan data inflasi Babel', 'direction' => 'inbound',
            'wilayah' => 'Bangka', 'timestamp' => now()->subHour(), 'priority' => 'normal'], $attributes));
    }

    public function test_database_contains_ciphertext_but_search_and_equality_work(): void
    {
        $chat = $this->chat();
        $raw = DB::table('chats')->first();
        $this->assertStringStartsWith('enc:', $raw->message);
        $this->assertStringStartsWith('enc:', $raw->contact_number);
        $this->assertSame(1, Chat::where('contact_number', '6281234567890')->count());
        $this->assertSame(1, Chat::where(['contact_number' => '6281234567890', 'wilayah' => 'Bangka'])->count());
        $this->assertSame(1, Chat::whereIn('contact_number', collect(['6281234567890']))->count());
        $this->assertSame(1, Chat::where('message', 'Permintaan data inflasi Babel')->count());
        $this->assertSame(1, Chat::textSearch('inflasi Babel')->count());
        $this->assertSame(1, Chat::textSearch('+62 812-3456-7890')->count());
        $this->assertSame(1, Chat::textSearch('7890')->count());
        $this->assertSame(0, Chat::textSearch('tidak cocok')->count());
        $chat->update(['message' => 'Konsultasi metodologi']);
        $this->assertSame(0, Chat::textSearch('inflasi')->count());
        $chat->delete();
        $this->assertSame(0, Chat::textSearch('metodologi')->count());
        $chat->restore();
        $this->assertSame(1, Chat::textSearch('metodologi')->count());
    }

    public function test_workflow_is_scoped_and_notes_are_encrypted(): void
    {
        $user = $this->operator();
        $chat = $this->chat();
        $this->actingAs($user);
        $this->postJson("/api/chats/{$chat->id}/assign", ['user_id' => 'me'])->assertOk()->assertJsonPath('assigned_to', $user->id);
        $this->postJson("/api/chats/{$chat->id}/assign", ['user_id' => null])->assertOk()->assertJsonPath('assigned_to', null);
        $this->postJson("/api/chats/{$chat->id}/escalate", ['needs_human' => true])->assertOk();
        $this->assertTrue($chat->fresh()->needs_human);
        $this->postJson("/api/chats/{$chat->id}/notes", ['body' => 'Catatan rahasia'])->assertCreated();
        $this->assertStringStartsWith('enc:', DB::table('chat_notes')->value('body'));
        $this->getJson("/api/chats/{$chat->id}/notes")->assertOk()->assertJsonPath('data.0.body', 'Catatan rahasia');
        $other = $this->chat(['wilayah' => 'Belitung']);
        $this->postJson("/api/chats/{$other->id}/escalate", [])->assertForbidden();
        $this->getJson("/api/chats/{$other->id}/notes")->assertForbidden();
        $this->assertDatabaseHas('pii_access_logs', ['action' => 'chat.assign']);
        $this->assertSame(1, ChatNote::count());
    }

    public function test_summary_command_has_local_fallback_and_does_not_repeat(): void
    {
        $this->chat();
        $this->chat(['direction' => 'outbound', 'message' => 'Data tersedia di publikasi BPS.', 'timestamp' => now()->subMinutes(40)]);
        $this->mock(AIFailoverService::class, function ($mock) {
            $mock->shouldReceive('generate')->once()->andReturn(['success' => false]);
        });
        $this->artisan('chats:summarize')->assertSuccessful();
        $summary = ConversationSummary::firstOrFail();
        $this->assertStringContainsString('Data tersedia', $summary->summary);
        $this->assertSame(2, $summary->message_count);
        $this->assertStringStartsWith('enc:', DB::table('conversation_summaries')->value('summary'));
        $this->artisan('chats:summarize')->assertSuccessful();
        $this->assertSame(1, ConversationSummary::count());
    }

    public function test_faq_requires_review_and_rejects_cross_region_access(): void
    {
        $this->actingAs($this->operator());
        $created = $this->postJson('/api/faq-versions', ['question' => 'Jam layanan?', 'answer' => 'Lihat jadwal resmi.'])
            ->assertCreated()->json('data.id');
        $this->postJson("/api/faq-versions/{$created}/publish")->assertUnprocessable();
        $this->postJson("/api/faq-versions/{$created}/submit-review")->assertOk();
        $this->postJson("/api/faq-versions/{$created}/publish")->assertOk();
        $this->assertSame('published', KnowledgeItem::first()->status);
        $this->actingAs($this->operator('Belitung'));
        $this->getJson("/api/faq-versions/{$created}")->assertForbidden();
        $this->postJson("/api/faq-versions/{$created}/archive")->assertForbidden();
    }

    public function test_retention_dry_run_preserves_then_purges_old_soft_deleted_pii(): void
    {
        $old = $this->chat();
        $old->forceFill(['created_at' => now()->subDays(181)])->save();
        $old->delete();
        $this->chat();
        $this->artisan('chats:prune --days=180 --dry-run')->assertSuccessful();
        $this->assertSame(2, Chat::withTrashed()->count());
        $this->artisan('chats:prune --days=180')->assertSuccessful();
        $this->assertSame(1, Chat::withTrashed()->count());
        $this->assertSame(0, DB::table('chat_search_tokens')->where('chat_id', $old->id)->count());
    }

    public function test_inbox_paginates_contacts_in_database(): void
    {
        $this->actingAs($this->operator());
        for ($i = 0; $i < 17; $i++) {
            $this->chat(['contact_number' => '62812'.str_pad((string) $i, 8, '0', STR_PAD_LEFT)]);
        }
        $this->getJson('/api/chats/documentation/list?year='.now()->year)
            ->assertOk()->assertJsonPath('total', 17)->assertJsonCount(15, 'data');
        $this->getJson('/api/chats/documentation/list?year='.now()->year.'&page=2')
            ->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_monitoring_cannot_override_own_region_with_query_parameter(): void
    {
        $this->actingAs($this->operator());
        $this->chat();
        $this->chat(['wilayah' => 'Belitung', 'contact_number' => '628999999999']);
        $this->getJson('/api/monitoring/pengawasan?wilayah=Belitung')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonCount(1, 'data');
    }

    public function test_main_operator_pages_render_with_real_blade_templates(): void
    {
        $this->withoutVite();
        $this->actingAs($this->operator());
        foreach ([
            '/dashboard', '/chat', '/knowledge', '/settings/templates', '/whatsapp',
            '/laporan', '/tts', '/analisis', '/monitoring', '/monitoring/pengawasan',
            '/data-explorer', '/bot-chat', '/ai-settings', '/users',
        ] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('Navigasi utama')
                ->assertSee('Lewati navigasi');
        }
    }

    public function test_login_explains_staff_access_without_external_font_dependency(): void
    {
        $this->withoutVite();
        $this->get('/login')->assertOk()
            ->assertSee('Masuk ke ruang kerja')
            ->assertSee('Provinsi Kepulauan Bangka Belitung')
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('api.fontshare.com', false);
    }

    public function test_service_desk_keeps_accessible_inbox_and_role_scoped_navigation(): void
    {
        $this->withoutVite();
        $user = $this->operator();
        $user->forceFill(['role' => 'petugas'])->save();
        $this->actingAs($user)->get('/chat')->assertOk()
            ->assertSee('aria-label="Filter prioritas"', false)
            ->assertSee('aria-label="Kirim balasan"', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('Daftar percakapan')
            ->assertDontSee('href="'.route('users').'"', false)
            ->assertDontSee('href="'.route('knowledge').'"', false);
        $this->get('/knowledge')->assertForbidden();
    }

    public function test_media_requires_login_and_region_authorization(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('media/example.txt', 'Contoh');
        $this->chat(['media_path' => 'media/example.txt']);
        $this->getJson('/storage/media/example.txt')->assertUnauthorized();
        $this->actingAs($this->operator('Belitung'));
        $this->get('/storage/media/example.txt')->assertNotFound();
        $this->actingAs($this->operator());
        $this->get('/storage/media/example.txt')->assertOk();
    }

    public function test_queued_pdf_is_private_and_download_is_owner_only(): void
    {
        Queue::fake();
        Storage::fake('local');
        $user = $this->operator();
        $chat = $this->chat();
        $this->actingAs($user);
        $id = $this->postJson("/api/chats/{$chat->id}/exports")->assertAccepted()->json('id');
        Queue::assertPushed(ExportConversationPdfJob::class);
        (new ExportConversationPdfJob($id, $chat->id, $user->id))->handle(app(PiiAuditService::class));
        $this->getJson("/api/chat-exports/{$id}")->assertOk()->assertJsonPath('status', 'ready');
        $this->assertStringNotContainsString('%PDF', Storage::disk('local')->get('exports/'.$id.'.enc'));
        $this->get("/api/chat-exports/{$id}/download")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->operator());
        $this->get("/api/chat-exports/{$id}/download")->assertNotFound();
    }
}
