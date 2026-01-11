<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

class RefreshTokenTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful token refresh.
     */
    public function test_user_can_refresh_token_successfully(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user',
                    'token',
                ],
            ]);

        // Old token should be revoked
        $this->assertEquals(1, $authData['user']->tokens()->count());

        // New token should be created
        $newTokenData = $response->json('data');
        $this->assertArrayHasKey('token', $newTokenData);
        $this->assertNotEquals($authData['token'], $newTokenData['token']);
    }

    /**
     * Test token refresh without authentication.
     */
    public function test_token_refresh_fails_without_authentication(): void
    {
        $response = $this->postJson('/api/v1/auth/refresh');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test token refresh with invalid token.
     */
    public function test_token_refresh_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = $this->withHeaders($headers)
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }


    /**
     * Test token refresh returns correct response structure.
     */
    public function test_token_refresh_returns_correct_response_structure(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Token refreshed successfully',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => [
                        'id',
                        'name',
                        'email',
                        'email_verified_at',
                        'created_at',
                        'updated_at',
                    ],
                    'token',
                ],
            ]);
    }

    /**
     * Test token refresh with multiple active tokens.
     */
    public function test_token_refresh_only_revokes_current_token(): void
    {
        $user = User::factory()->create();

        // Create multiple tokens
        $token1 = $user->createToken('Token 1')->plainTextToken;
        $token2 = $user->createToken('Token 2')->plainTextToken;
        $token3 = $user->createToken('Token 3')->plainTextToken;

        // Refresh with token2
        $response = $this->withHeaders($this->getAuthHeaders($token2))
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(200);

        // Should have 3 tokens (token2 revoked, new one created)
        $this->assertEquals(3, $user->tokens()->count());

        // Verify which tokens remain
        $remainingTokens = $user->tokens()->pluck('name')->toArray();
        $this->assertContains('Token 1', $remainingTokens);
        $this->assertContains('Token 3', $remainingTokens);
        $this->assertNotContains('Token 2', $remainingTokens);
    }

    /**
     * Test token refresh with expired token.
     */
    public function test_token_refresh_fails_with_expired_token(): void
    {
        $authData = $this->createUserWithToken();

        // Manually expire the token
        $authData['user']->tokens()->first()->update([
            'expires_at' => now()->subMinutes(1),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->postJson('/api/v1/auth/refresh');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }
}
