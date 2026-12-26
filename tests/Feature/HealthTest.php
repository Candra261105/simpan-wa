<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $this->getJson('/api/health/ping')->assertOk()->assertJsonPath('message', 'pong');
        $response = $this->getJson('/api/health');
        $this->assertContains($response->status(), [200, 503]);
        $response->assertJsonPath('checks.database.status', 'ok');
        $this->assertArrayNotHasKey('error', $response->json('checks.database'));
    }
}
