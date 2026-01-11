<?php

namespace Tests\Feature\User;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class TokensTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test getting user tokens successfully.
     */
    public function test_user_can_get_tokens_successfully(): void
    {
        $authData = $this->createUserWithToken();

        // Create additional tokens
        $authData['user']->createToken('Token 1');
        $authData['user']->createToken('Token 2');

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/v1/user/tokens');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'created_at',
                        'last_used_at',
                    ],
                ],
            ]);

        // Should return all tokens
        $tokenData = $response->json('data');
        $this->assertCount(3, $tokenData);
    }

    /**
     * Test getting tokens fails without authentication.
     */
    public function test_get_tokens_fails_without_authentication(): void
    {
        $response = $this->getJson('/api/v1/user/tokens');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test getting tokens with invalid token.
     */
    public function test_get_tokens_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = $this->withHeaders($headers)
            ->getJson('/api/v1/user/tokens');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test getting tokens returns correct response structure.
     */
    public function test_get_tokens_returns_correct_response_structure(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/v1/user/tokens');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'created_at',
                        'last_used_at',
                    ],
                ],
            ]);
    }

    /**
     * Test revoking a specific token successfully.
     */
    public function test_user_can_revoke_specific_token_successfully(): void
    {
        $user = User::factory()->create();

        // Create multiple tokens
        $token1 = $user->createToken('Token 1');
        $token2 = $user->createToken('Token 2');
        $token3 = $user->createToken('Token 3');
        $authToken = $user->createToken('Auth Token')->plainTextToken;

        $this->assertEquals(4, $user->tokens()->count());

        $response = $this->withHeaders($this->getAuthHeaders($authToken))
            ->deleteJson("/api/v1/user/tokens/{$token2->accessToken->id}");

        $response->assertStatus(204);

        // Should have 3 tokens now
        $this->assertEquals(3, $user->tokens()->count());

        // Verify correct token was revoked
        $remainingTokens = $user->tokens()->pluck('name')->toArray();
        $this->assertContains('Token 1', $remainingTokens);
        $this->assertContains('Token 3', $remainingTokens);
        $this->assertContains('Auth Token', $remainingTokens);
        $this->assertNotContains('Token 2', $remainingTokens);
    }

    /**
     * Test revoking token fails without authentication.
     */
    public function test_revoke_token_fails_without_authentication(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Test Token');

        $response = $this->deleteJson("/api/v1/user/tokens/{$token->accessToken->id}");

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test revoking non-existent token.
     */
    public function test_revoke_non_existent_token(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->deleteJson('/api/v1/user/tokens/999');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Token not found',
            ]);
    }

    /**
     * Test revoking token of another user.
     */
    public function test_revoke_token_of_another_user(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $token1 = $user1->createToken('User 1 Token')->plainTextToken;
        $token2 = $user2->createToken('User 2 Token');

        $response = $this->withHeaders($this->getAuthHeaders($token1))
            ->deleteJson("/api/v1/user/tokens/{$token2->accessToken->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Token not found',
            ]);

        // User 2 should still have their token
        $this->assertEquals(1, $user2->tokens()->count());
    }

    /**
     * Test revoking current token.
     */
    public function test_revoke_current_token(): void
    {
        $authData = $this->createUserWithToken();
        $user = $authData['user'];

        // Get the auth token ID (first token created)
        $authTokenId = $user->tokens()->first()->id;

        // Create additional tokens
        $token1 = $user->createToken('Token 1');
        $token2 = $user->createToken('Token 2');

        // Revoke the auth token
        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->deleteJson("/api/v1/user/tokens/{$authTokenId}");

        $response->assertStatus(204);

        // Should have 2 tokens remaining
        $this->assertEquals(2, $user->tokens()->count());
    }

    /**
     * Test revoking all tokens except current.
     */
    public function test_revoke_all_tokens_except_current(): void
    {
        $user = User::factory()->create();

        // Create multiple tokens
        $token1 = $user->createToken('Token 1');
        $token2 = $user->createToken('Token 2');
        $token3 = $user->createToken('Token 3');
        $authToken = $user->createToken('Current Token')->plainTextToken;

        $this->assertEquals(4, $user->tokens()->count());

        $response = $this->withHeaders($this->getAuthHeaders($authToken))
            ->deleteJson('/api/v1/user/tokens');

        $response->assertStatus(204);

        // Should have only 1 token (the current one)
        $this->assertEquals(1, $user->tokens()->count());

        // Verify the remaining token is the current one
        $remainingToken = $user->tokens()->first();
        $this->assertEquals('Current Token', $remainingToken->name);
    }

    /**
     * Test revoking all tokens fails without authentication.
     */
    public function test_revoke_all_tokens_fails_without_authentication(): void
    {
        $response = $this->deleteJson('/api/v1/user/tokens');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test revoking all tokens with invalid token.
     */
    public function test_revoke_all_tokens_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = $this->withHeaders($headers)
            ->deleteJson('/api/v1/user/tokens');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test revoking all tokens returns correct response structure.
     */
    public function test_revoke_all_tokens_returns_correct_response_structure(): void
    {
        $authData = $this->createUserWithToken();

        // Create additional tokens
        $authData['user']->createToken('Token 1');
        $authData['user']->createToken('Token 2');

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->deleteJson('/api/v1/user/tokens');

        $response->assertStatus(204);
    }
}
