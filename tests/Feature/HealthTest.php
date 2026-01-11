<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test health check endpoint returns success.
     */
    public function test_health_check_returns_success(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'timestamp',
                'version',
            ]);
    }

    /**
     * Test health check returns correct status.
     */
    public function test_health_check_returns_ok_status(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ok',
            ]);
    }

    /**
     * Test health check returns timestamp.
     */
    public function test_health_check_returns_timestamp(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);

        $responseData = $response->json();
        $this->assertArrayHasKey('timestamp', $responseData);

        // Verify timestamp is in ISO 8601 format
        $timestamp = $responseData['timestamp'];
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/',
            $timestamp
        );
    }

    /**
     * Test health check returns version.
     */
    public function test_health_check_returns_version(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);

        $responseData = $response->json();
        $this->assertArrayHasKey('version', $responseData);
        $this->assertEquals('1.0.0', $responseData['version']);
    }

    /**
     * Test health check works without authentication.
     */
    public function test_health_check_works_without_authentication(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);
    }

    /**
     * Test health check works with authentication.
     */
    public function test_health_check_works_with_authentication(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/health');

        $response->assertStatus(200);
    }

    /**
     * Test health check accepts different HTTP methods.
     */
    public function test_health_check_accepts_get_method(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200);
    }

    public function test_health_check_rejects_post_method(): void
    {
        $response = $this->postJson('/api/health');

        $response->assertStatus(405); // Method Not Allowed
    }

    public function test_health_check_rejects_put_method(): void
    {
        $response = $this->putJson('/api/health');

        $response->assertStatus(405); // Method Not Allowed
    }

    public function test_health_check_rejects_delete_method(): void
    {
        $response = $this->deleteJson('/api/health');

        $response->assertStatus(405); // Method Not Allowed
    }

    /**
     * Test health check returns JSON.
     */
    public function test_health_check_returns_json_content_type(): void
    {
        $response = $this->get('/api/health');

        $response->assertHeader('Content-Type', 'application/json');
    }

    /**
     * Test health check returns correct response structure.
     */
    public function test_health_check_returns_correct_response_structure(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'timestamp',
                'version',
            ])
            ->assertJson([
                'status' => 'ok',
                'version' => '1.0.0',
            ]);
    }

    /**
     * Test health check is fast.
     */
    public function test_health_check_response_time(): void
    {
        $startTime = microtime(true);

        $response = $this->getJson('/api/health');

        $endTime = microtime(true);
        $responseTime = ($endTime - $startTime) * 1000; // Convert to milliseconds

        // Health check should be very fast (less than 100ms)
        $this->assertLessThan(100, $responseTime);
    }
}
