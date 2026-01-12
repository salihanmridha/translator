<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UpdateModelAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful model access update (enable)
     */
    public function test_user_can_enable_model_access_successfully(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $modelAccess = UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => false, // Initially disabled
            'usage_count' => 5,
            'last_used_at' => now()->subDays(1),
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'model_id',
                    'is_enabled',
                    'last_used_at',
                    'usage_count',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_enabled', true);

        // Verify database was updated
        $this->assertDatabaseHas('user_model_access', [
            'id' => $modelAccess->id,
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
        ]);
    }

    /**
     * Test successful model access update (disable)
     */
    public function test_user_can_disable_model_access_successfully(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $modelAccess = UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true, // Initially enabled
            'usage_count' => 10,
            'last_used_at' => now()->subHours(2),
        ]);

        $updateData = [
            'is_enabled' => false,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_enabled', false);

        // Verify database was updated
        $this->assertDatabaseHas('user_model_access', [
            'id' => $modelAccess->id,
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => false,
        ]);
    }

    /**
     * Test update creates new model access record if it doesn't exist
     */
    public function test_update_creates_new_model_access_record(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        // No model access record initially

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_enabled', true);

        // Verify new record was created
        $this->assertDatabaseHas('user_model_access', [
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
        ]);
    }

    /**
     * Test update fails with non-existent API key
     */
    public function test_update_fails_with_non_existent_api_key(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'is_active' => true,
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson('/api/v1/keys/999999/models/' . $model->id, $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test update fails with API key owned by different user
     */
    public function test_update_fails_with_api_key_owned_by_different_user(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'is_active' => true,
        ]);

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
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user2->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test update fails with non-existent model
     */
    public function test_update_fails_with_non_existent_model(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson('/api/v1/keys/' . $apiKey->id . '/models/999999', $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Model not found for this provider',
            ]);
    }

    /**
     * Test update fails with model from different provider
     */
    public function test_update_fails_with_model_from_different_provider(): void
    {
        $user = User::factory()->create();
        $provider1 = AIProvider::factory()->create();
        $provider2 = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider2->id, // Different provider
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider1->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Model not found for this provider',
            ]);
    }

    /**
     * Test update fails with inactive model
     */
    public function test_update_fails_with_inactive_model(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'is_active' => false, // Inactive model
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Model not found for this provider',
            ]);
    }

    /**
     * Test update validation with invalid is_enabled
     */
    public function test_update_fails_with_invalid_is_enabled(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'is_enabled' => 'invalid', // Not a boolean
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['is_enabled']);
    }

    /**
     * Test update without authentication
     */
    public function test_update_fails_without_authentication(): void
    {
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test update response structure
     */
    public function test_update_response_structure(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'description' => 'Advanced language model',
            'max_tokens' => 8192,
            'cost_per_input_token' => 0.00003,
            'cost_per_output_token' => 0.00006,
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $modelAccess = UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => false,
            'usage_count' => 5,
            'last_used_at' => now()->subDays(1),
        ]);

        $updateData = [
            'is_enabled' => true,
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->putJson("/api/v1/keys/{$apiKey->id}/models/{$model->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'model_id',
                    'is_enabled',
                    'last_used_at',
                    'usage_count',
                ],
            ]);
    }
}
