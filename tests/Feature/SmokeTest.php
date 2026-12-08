<?php

namespace Tests\Feature;

use Tests\TestCase;

class SmokeTest extends TestCase
{
    public function test_application_health_endpoint_returns_successful_response(): void
    {
        $response = $this->get('/up');

        $response->assertOk();
    }
}
