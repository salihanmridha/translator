<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful user logout.
     */
    public function test_user_can_logout_successfully(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Logged out successfully',
            ]);

        // Token should be revoked
        $this->assertEquals(0, $authData['user']->tokens()->count());
    }

    /**
     * Test logout without authentication token.
     */
    public function test_logout_fails_without_authentication(): void
    {
        $response = $this->postJson('/api/v1/auth/logout');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test logout with invalid token.
     */
    public function test_logout_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = $this->withHeaders($headers)
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test logout with expired token.
     */
    public function test_logout_fails_with_expired_token(): void
    {
        $authData = $this->createUserWithToken();

        // Manually expire the token
        $authData['user']->tokens()->first()->update([
            'expires_at' => now()->subMinutes(1),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test logout with multiple active tokens.
     */
    public function test_logout_only_revokes_current_token(): void
    {
        $user = User::factory()->create();

        // Create multiple tokens
        $token1 = $user->createToken('Token 1')->plainTextToken;
        $token2 = $user->createToken('Token 2')->plainTextToken;
        $token3 = $user->createToken('Token 3')->plainTextToken;

        // Logout with token2
        $response = $this->withHeaders($this->getAuthHeaders($token2))
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200);

        // Only token2 should be revoked
        $this->assertEquals(2, $user->tokens()->count());

        // Verify which tokens remain
        $remainingTokens = $user->tokens()->pluck('name')->toArray();
        $this->assertContains('Token 1', $remainingTokens);
        $this->assertContains('Token 3', $remainingTokens);
        $this->assertNotContains('Token 2', $remainingTokens);
    }

    /**
     * Test logout returns correct response structure.
     */
    public function test_logout_returns_correct_response_structure(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
            ])
            ->assertJson([
                'success' => true,
                'message' => 'Logged out successfully',
            ]);
    }
}
