<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UpdateApiKeyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful API key update
     */
    public function test_user_can_update_api_key_successfully(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => 'Updated Key Name',
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'id',
                    'provider' => [
                        'id',
                        'name',
                        'display_name',
                    ],
                    'key_name',
                    'key_identifier',
                    'is_valid',
                    'is_active',
                    'last_validated_at',
                    'validation_error',
                    'usage_count',
                    'created_at',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.key_name', 'Updated Key Name')
            ->assertJsonPath('data.is_active', false);

        // Verify database was updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'key_name' => 'Updated Key Name',
            'is_active' => false,
        ]);
    }

    /**
     * Test partial update (only key_name)
     */
    public function test_partial_update_with_only_key_name(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => 'New Key Name Only',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonPath('data.key_name', 'New Key Name Only')
            ->assertJsonPath('data.is_active', true); // Should remain unchanged

        // Verify database was updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'key_name' => 'New Key Name Only',
            'is_active' => true,
        ]);
    }

    /**
     * Test partial update (only is_active)
     */
    public function test_partial_update_with_only_is_active(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonPath('data.key_name', 'Original Key Name') // Should remain unchanged
            ->assertJsonPath('data.is_active', false);

        // Verify database was updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'key_name' => 'Original Key Name',
            'is_active' => false,
        ]);
    }

    /**
     * Test update fails with non-existent key
     */
    public function test_update_fails_with_non_existent_key(): void
    {
        $user = User::factory()->create();

        $updateData = [
            'key_name' => 'Updated Key Name',
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson('/api/v1/keys/999999', $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test update fails with key owned by different user
     */
    public function test_update_fails_with_key_owned_by_different_user(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user1->id,
            'provider_id' => $provider->id,
            'key_name' => 'User 1 Key',
            'encrypted_api_key' => encrypt('user1-key'),
            'key_identifier' => 'sk-user1****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => 'Trying to update user 1 key',
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user2->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);

        // Verify database was not updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user1->id,
            'key_name' => 'User 1 Key',
            'is_active' => true,
        ]);
    }

    /**
     * Test update validation with invalid key_name
     */
    public function test_update_fails_with_invalid_key_name(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => '', // Empty key name
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['key_name']);

        // Verify database was not updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'key_name' => 'Original Key Name',
            'is_active' => true,
        ]);
    }

    /**
     * Test update validation with invalid is_active
     */
    public function test_update_fails_with_invalid_is_active(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => 'Updated Key Name',
            'is_active' => 'invalid', // Not a boolean
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['is_active']);

        // Verify database was not updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'key_name' => 'Original Key Name',
            'is_active' => true,
        ]);
    }

    /**
     * Test update with empty request body
     */
    public function test_update_with_empty_request_body(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", []);

        // Empty body is valid - no changes will be made
        $response->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    /**
     * Test update with long key_name
     */
    public function test_update_fails_with_too_long_key_name(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => str_repeat('a', 101), // 101 characters, max is 100
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['key_name']);
    }

    /**
     * Test update response structure
     */
    public function test_update_response_structure(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 25,
            'last_validated_at' => now()->subHours(2),
            'created_at' => now()->subDays(5),
        ]);

        $updateData = [
            'key_name' => 'Updated Key Name',
            'is_active' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'id',
                    'provider' => [
                        'id',
                        'name',
                        'display_name',
                    ],
                    'key_name',
                    'key_identifier',
                    'is_valid',
                    'is_active',
                    'last_validated_at',
                    'validation_error',
                    'usage_count',
                    'created_at',
                ],
            ]);
    }

    /**
     * Test update without authentication
     */
    public function test_update_fails_without_authentication(): void
    {
        $provider = AIProvider::factory()->create();
        $apiKey = UserApiKey::factory()->create([
            'provider_id' => $provider->id,
            'key_name' => 'Original Key Name',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'key_name' => 'Updated Key Name',
            'is_active' => false,
        ];

        $response = $this->putJson("/api/v1/keys/{$apiKey->id}", $updateData);

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }
}
