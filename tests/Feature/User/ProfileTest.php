<?php

namespace Tests\Feature\User;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test getting user profile successfully.
     */
    public function test_user_can_get_profile_successfully(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'id',
                    'name',
                    'email',
                    'email_verified_at',
                    'created_at',
                    'updated_at',
                ],
            ]);

        $response->assertJson([
            'success' => true,
            'data' => [
                'id' => $authData['user']->id,
                'name' => $authData['user']->name,
                'email' => $authData['user']->email,
            ],
        ]);
    }

    /**
     * Test getting profile without authentication.
     */
    public function test_get_profile_fails_without_authentication(): void
    {
        $response = $this->getJson('/api/v1/user/profile');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test getting profile with invalid token.
     */
    public function test_get_profile_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $response = $this->withHeaders($headers)
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test getting profile returns correct response structure.
     */
    public function test_get_profile_returns_correct_response_structure(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'id',
                    'name',
                    'email',
                    'email_verified_at',
                    'created_at',
                    'updated_at',
                ],
            ]);
    }

    /**
     * Test getting profile with verified email.
     */
    public function test_get_profile_with_verified_email(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(200);

        $profileData = $response->json('data');
        $this->assertNotNull($profileData['email_verified_at']);
    }

    /**
     * Test getting profile with unverified email.
     */
    public function test_get_profile_with_unverified_email(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(200);

        $profileData = $response->json('data');
        $this->assertNull($profileData['email_verified_at']);
    }

    /**
     * Test getting profile excludes sensitive data.
     */
    public function test_get_profile_excludes_sensitive_data(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(200);

        $profileData = $response->json('data');

        // Ensure sensitive fields are not included
        $this->assertArrayNotHasKey('password', $profileData);
        $this->assertArrayNotHasKey('remember_token', $profileData);
    }

    /**
     * Test getting profile with expired token.
     */
    public function test_get_profile_fails_with_expired_token(): void
    {
        $authData = $this->createUserWithToken();

        // Manually expire token
        $authData['user']->tokens()->first()->update([
            'expires_at' => now()->subMinutes(1),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->getJson('/api/v1/user/profile');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }
}
