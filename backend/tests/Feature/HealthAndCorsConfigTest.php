<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthAndCorsConfigTest extends TestCase
{
    public function test_public_api_health_and_framework_up_endpoints_return_ok(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'flatcrew-api')
            ->assertJsonStructure(['status', 'service', 'timestamp']);

        $this->get('/up')->assertOk();
    }

    public function test_api_health_emits_cors_headers_for_frontend_origins(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5500',
        ])->getJson('/api/health');

        $response->assertOk();
        $this->assertNotNull($response->headers->get('Access-Control-Allow-Origin'));
    }
}
