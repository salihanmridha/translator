<?php

namespace Tests\Feature\User;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test updating user profile successfully.
     */
    public function test_user_can_update_profile_successfully(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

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

        $this->assertDatabaseHas('users', [
            'id' => $authData['user']->id,
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ]);
    }

    /**
     * Test updating profile with only name.
     */
    public function test_user_can_update_profile_with_name_only(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'name' => 'Updated Name Only',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(200);

        // Email should remain unchanged
        $this->assertDatabaseHas('users', [
            'id' => $authData['user']->id,
            'name' => 'Updated Name Only',
            'email' => $authData['user']->email,
        ]);
    }

    /**
     * Test updating profile with only email.
     */
    public function test_user_can_update_profile_with_email_only(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'email' => 'newemail@example.com',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(200);

        // Name should remain unchanged
        $this->assertDatabaseHas('users', [
            'id' => $authData['user']->id,
            'name' => $authData['user']->name,
            'email' => 'newemail@example.com',
        ]);
    }

    /**
     * Test updating profile fails without authentication.
     */
    public function test_update_profile_fails_without_authentication(): void
    {
        $updateData = [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ];

        $response = $this->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test updating profile with invalid email format.
     */
    public function test_update_profile_fails_with_invalid_email_format(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'invalid-email-format',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * Test updating profile with duplicate email.
     */
    public function test_update_profile_fails_with_duplicate_email(): void
    {
        $existingUser = User::factory()->create(['email' => 'existing@example.com']);
        $authData = $this->createUserWithToken();

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'existing@example.com',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * Test updating profile with too long name.
     */
    public function test_update_profile_fails_with_too_long_name(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'name' => str_repeat('a', 256),
            'email' => 'updated@example.com',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    /**
     * Test updating profile with empty data.
     */
    public function test_update_profile_with_empty_data_returns_current_profile(): void
    {
        $authData = $this->createUserWithToken();

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', []);

        $response->assertStatus(200);

        // Profile should remain unchanged
        $this->assertDatabaseHas('users', [
            'id' => $authData['user']->id,
            'name' => $authData['user']->name,
            'email' => $authData['user']->email,
        ]);
    }

    /**
     * Test updating profile returns correct response structure.
     */
    public function test_update_profile_returns_correct_response_structure(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Profile updated successfully',
            ])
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
     * Test updating profile with same email.
     */
    public function test_update_profile_with_same_email(): void
    {
        $authData = $this->createUserWithToken();

        $updateData = [
            'email' => $authData['user']->email,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($authData['token']))
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(200);

        // Email should remain unchanged
        $this->assertDatabaseHas('users', [
            'id' => $authData['user']->id,
            'email' => $authData['user']->email,
        ]);
    }

    /**
     * Test updating profile with invalid token.
     */
    public function test_update_profile_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $updateData = [
            'name' => 'Updated Name',
            'email' => 'updated@example.com',
        ];

        $response = $this->withHeaders($headers)
            ->putJson('/api/v1/user/profile', $updateData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }
}
