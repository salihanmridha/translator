<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ShowApiKeyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful API key details retrieval
     */
    public function test_user_can_get_api_key_details_successfully(): void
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
            'model_name' => 'gpt-4o',
            'display_name' => 'GPT-4o',
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 25,
            'last_validated_at' => now()->subHours(2),
            'created_at' => now()->subDays(5),
        ]);

        // Create model access records with different models
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model1->id,
            'is_enabled' => true,
            'usage_count' => 10,
            'last_used_at' => now()->subHour(),
            'created_at' => now()->subDays(3),
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model2->id,
            'is_enabled' => true,
            'usage_count' => 5,
            'last_used_at' => now()->subHours(2),
            'created_at' => now()->subDays(2),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}");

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
                    'available_models' => [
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
                        ]
                    ],
                    'created_at',
                ],
            ]);
    }

    /**
     * Test API key details for non-existent key
     */
    public function test_show_fails_with_non_existent_key(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys/999999');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test API key details for key owned by different user
     */
    public function test_show_fails_with_key_owned_by_different_user(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user1->id,
            'provider_id' => $provider->id,
            'key_name' => 'User 1 API Key',
            'encrypted_api_key' => encrypt('user1-key'),
            'key_identifier' => 'sk-user1****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user2->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test API key details response structure
     */
    public function test_show_response_structure(): void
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
            'key_name' => 'My Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 25,
            'last_validated_at' => now()->subHours(2),
            'created_at' => now()->subDays(5),
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
            'usage_count' => 10,
            'last_used_at' => now()->subHour(),
            'created_at' => now()->subDays(3),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}");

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
                    'available_models' => [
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
                        ]
                    ],
                    'created_at',
                ],
            ]);
    }

    /**
     * Test API key details with no models
     */
    public function test_show_with_no_models(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 25,
            'last_validated_at' => now()->subHours(2),
            'created_at' => now()->subDays(5),
        ]);

        // No model access records
        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.available_models', [])
            ->assertJsonCount(0, 'data.available_models');
    }

    /**
     * Test API key details with disabled models
     */
    public function test_show_with_disabled_models(): void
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
            'model_name' => 'gpt-4o',
            'display_name' => 'GPT-4o',
            'is_active' => true,
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 25,
            'last_validated_at' => now()->subHours(2),
            'created_at' => now()->subDays(5),
        ]);

        // Create model access records (one enabled, one disabled) with different models
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model1->id,
            'is_enabled' => true,
            'usage_count' => 10,
            'last_used_at' => now()->subHour(),
            'created_at' => now()->subDays(3),
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model2->id,
            'is_enabled' => false,
            'usage_count' => 5,
            'last_used_at' => now()->subDays(1),
            'created_at' => now()->subDays(2),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200);

        // Check that both models are present with correct is_enabled values
        $models = $response->json('data.available_models');
        $this->assertCount(2, $models);

        // Check that we have one enabled and one disabled model
        $enabledCount = collect($models)->where('is_enabled', true)->count();
        $disabledCount = collect($models)->where('is_enabled', false)->count();
        $this->assertEquals(1, $enabledCount);
        $this->assertEquals(1, $disabledCount);
    }

    /**
     * Test API key details with validation error
     */
    public function test_show_with_validation_error(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $lastValidatedAt = now()->subHours(1);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Invalid API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false,
            'is_active' => true,
            'validation_error' => 'API key validation failed',
            'last_validated_at' => $lastValidatedAt,
            'created_at' => now()->subDays(5),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.is_valid', false)
            ->assertJsonPath('data.validation_error', 'API key validation failed');

        // Check that last_validated_at exists and is a valid timestamp
        $this->assertNotNull($response->json('data.last_validated_at'));
    }
}
