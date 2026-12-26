<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ChatController;
use App\Jobs\ProcessWaIncomingMessageJob;
use App\Services\ConversationLease;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookQueueTest extends TestCase
{
    public function test_webhook_rejects_missing_secret_and_acks_before_processing(): void
    {
        Queue::fake();
        $payload = ['session_key' => 'wa_test', 'contact_number' => '6281234567890', 'message' => 'Permintaan data'];
        $this->postJson('/api/wa/incoming', $payload)->assertUnauthorized();
        Queue::assertNothingPushed();
        $this->withHeader('X-WA-Secret', 'test-secret')->postJson('/api/wa/incoming', $payload)
            ->assertAccepted()->assertJsonPath('queued', true);
        Queue::assertPushed(ProcessWaIncomingMessageJob::class, fn ($job) => $job->data['message'] === 'Permintaan data'
            && $job instanceof ShouldBeEncrypted);
    }

    public function test_webhook_is_rate_limited(): void
    {
        Queue::fake();
        $this->withHeader('X-WA-Secret', 'test-secret');
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/wa/incoming', ['session_key' => 'wa_test', 'contact_number' => '6281234567890'])
                ->assertAccepted();
        }
        $this->postJson('/api/wa/incoming', ['session_key' => 'wa_test', 'contact_number' => '6281234567890'])
            ->assertStatus(429);
    }

    public function test_processing_server_error_is_retried_not_silently_acknowledged(): void
    {
        $controller = \Mockery::mock(ChatController::class);
        $controller->shouldReceive('processIncoming')->once()->andReturn(response()->json(['error' => 'db down'], 500));
        app()->instance(ChatController::class, $controller);
        $this->expectException(\RuntimeException::class);
        (new ProcessWaIncomingMessageJob([]))->handle();
    }

    public function test_collision_lease_is_exclusive_and_expires(): void
    {
        Cache::flush();
        $leases = new ConversationLease;
        $this->assertTrue($leases->claim('Bangka', '6281234567890', 'petugas-a'));
        $this->assertTrue($leases->claim('Bangka', '6281234567890', 'petugas-a'));
        $this->assertFalse($leases->claim('Bangka', '6281234567890', 'petugas-b'));
        $this->travel(91)->seconds();
        $this->assertTrue($leases->claim('Bangka', '6281234567890', 'petugas-b'));
    }

    public function test_horizon_requires_login_even_locally(): void
    {
        $this->getJson('/horizon')->assertUnauthorized();
    }
}
