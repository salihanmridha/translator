<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GetApiKeyModelsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful retrieval of API key models
     */
    public function test_user_can_get_api_key_models_successfully(): void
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

        // Create model access records
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
            'usage_count' => 25,
            'last_used_at' => now()->subHours(2),
            'created_at' => now()->subDays(5),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'id',
                        'model_name',
                        'display_name',
                        'description',
                        'max_tokens',
                        'cost_per_input_token',
                        'cost_per_output_token',
                        'is_enabled',
                        'last_used_at',
                        'usage_count',
                    ],
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', $model->id)
            ->assertJsonPath('data.0.model_name', 'gpt-4')
            ->assertJsonPath('data.0.display_name', 'GPT-4')
            ->assertJsonPath('data.0.description', 'Advanced language model')
            ->assertJsonPath('data.0.max_tokens', 8192)
            ->assertJsonPath('data.0.is_enabled', true)
            ->assertJsonPath('data.0.usage_count', 25);

        // Check cost values with numeric comparison (database may return different decimal precision)
        $this->assertEquals(0.00003, (float) $response->json('data.0.cost_per_input_token'));
        $this->assertEquals(0.00006, (float) $response->json('data.0.cost_per_output_token'));
    }

    /**
     * Test API key models with no models
     */
    public function test_get_models_with_no_models(): void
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

        // No model access records created

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data');
    }

    /**
     * Test API key models with mixed enabled/disabled models
     */
    public function test_get_models_with_mixed_enabled_disabled(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model1 = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);
        $model2 = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4o-mini',
            'display_name' => 'GPT-4o Mini',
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

        // Create model access records (one enabled, one disabled)
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model1->id,
            'is_enabled' => true,
            'usage_count' => 10,
            'last_used_at' => now()->subHours(1),
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model2->id,
            'is_enabled' => false,
            'usage_count' => 5,
            'last_used_at' => now()->subDays(1),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data') // Only enabled model is returned
            ->assertJsonPath('data.0.is_enabled', true);
    }

    /**
     * Test API key models with inactive models filtered out
     */
    public function test_get_models_filters_inactive_models(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $activeModel = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);
        $inactiveModel = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-3.5',
            'display_name' => 'GPT-3.5',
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

        // Create model access records for both models
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $activeModel->id,
            'is_enabled' => true,
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $inactiveModel->id,
            'is_enabled' => true,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data') // Only active model should be returned
            ->assertJsonPath('data.0.model_name', 'gpt-4')
            ->assertJsonPath('data.0.display_name', 'GPT-4');
    }

    /**
     * Test get models fails with non-existent API key
     */
    public function test_get_models_fails_with_non_existent_key(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys/999999/models');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test get models fails with key owned by different user
     */
    public function test_get_models_fails_with_key_owned_by_different_user(): void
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

        $response = $this->withHeaders($this->getAuthHeaders($user2->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test get models without authentication
     */
    public function test_get_models_fails_without_authentication(): void
    {
        $provider = AIProvider::factory()->create();
        $apiKey = UserApiKey::factory()->create([
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $response = $this->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test get models with invalid API key
     */
    public function test_get_models_with_invalid_api_key(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Invalid API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false, // Invalid key
            'is_active' => true,
        ]);

        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data') // Still returns models, even for invalid keys
            ->assertJsonPath('data.0.model_name', 'gpt-4');
    }

    /**
     * Test get models response structure with null values
     */
    public function test_get_models_response_with_null_values(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();
        $model = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'description' => null,
            'max_tokens' => null,
            'cost_per_input_token' => null,
            'cost_per_output_token' => null,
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

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
            'usage_count' => 0,
            'last_used_at' => null,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}/models");

        $response->assertStatus(200)
            ->assertJsonPath('data.0.description', null)
            ->assertJsonPath('data.0.max_tokens', null)
            ->assertJsonPath('data.0.cost_per_input_token', null)
            ->assertJsonPath('data.0.cost_per_output_token', null)
            ->assertJsonPath('data.0.last_used_at', null)
            ->assertJsonPath('data.0.usage_count', 0);
    }
}
