<?php

namespace Tests\Feature\Model;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GetAvailableModelsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful retrieval of available models
     */
    public function test_user_can_get_available_models_successfully(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
        ]);

        $model1 = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'description' => 'Advanced language model',
            'max_tokens' => 8192,
            'cost_per_input_token' => 0.00003,
            'cost_per_output_token' => 0.00006,
            'is_active' => true,
        ]);

        $model2 = AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4o-mini',
            'display_name' => 'GPT-4o Mini',
            'description' => 'Efficient language model',
            'max_tokens' => 4096,
            'cost_per_input_token' => 0.00001,
            'cost_per_output_token' => 0.00002,
            'is_active' => true,
        ]);

        $apiKey1 = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'OpenAI Key 1',
            'encrypted_api_key' => encrypt('openai-key-1'),
            'key_identifier' => 'sk-open1****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 25,
            'created_at' => now()->subDays(10),
        ]);

        $apiKey2 = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'OpenAI Key 2',
            'encrypted_api_key' => encrypt('openai-key-2'),
            'key_identifier' => 'sk-open2****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 50,
            'created_at' => now()->subDays(5),
        ]);

        // Create model access records
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey1->id,
            'model_id' => $model1->id,
            'is_enabled' => true,
            'usage_count' => 15,
            'last_used_at' => now()->subHours(2),
            'created_at' => now()->subDays(8),
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey1->id,
            'model_id' => $model2->id,
            'is_enabled' => false,
            'usage_count' => 10,
            'last_used_at' => now()->subDays(1),
            'created_at' => now()->subDays(7),
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey2->id,
            'model_id' => $model1->id,
            'is_enabled' => true,
            'usage_count' => 25,
            'last_used_at' => now()->subMinutes(30),
            'created_at' => now()->subDays(4),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/models/available');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'providers' => [
                        '*' => [
                            'provider_id',
                            'provider_name',
                            'provider_display_name',
                            'api_keys' => [
                                '*' => [
                                    'key_id',
                                    'key_name',
                                    'key_identifier',
                                    'models' => [
                                        '*' => [
                                            'model_id',
                                            'model_name',
                                            'display_name',
                                            'is_enabled',
                                            'last_used_at',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.providers.0.provider_id', $provider->id)
            ->assertJsonPath('data.providers.0.provider_name', 'openai')
            ->assertJsonPath('data.providers.0.provider_display_name', 'OpenAI')
            ->assertJsonCount(2, 'data.providers.0.api_keys')
            ->assertJsonPath('data.providers.0.api_keys.0.key_id', $apiKey1->id)
            ->assertJsonPath('data.providers.0.api_keys.0.key_name', 'OpenAI Key 1')
            ->assertJsonPath('data.providers.0.api_keys.0.key_identifier', 'sk-open1****')
            ->assertJsonCount(1, 'data.providers.0.api_keys.0.models') // Only enabled model is returned
            ->assertJsonPath('data.providers.0.api_keys.0.models.0.model_id', $model1->id)
            ->assertJsonPath('data.providers.0.api_keys.0.models.0.model_name', 'gpt-4')
            ->assertJsonPath('data.providers.0.api_keys.0.models.0.display_name', 'GPT-4')
            ->assertJsonPath('data.providers.0.api_keys.0.models.0.is_enabled', true);
    }

    /**
     * Test available models with no API keys
     */
    public function test_get_available_models_with_no_api_keys(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/models/available');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'providers' => [],
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data.providers');
    }

    /**
     * Test available models with only invalid API keys
     */
    public function test_get_available_models_with_only_invalid_keys(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Invalid Key',
            'encrypted_api_key' => encrypt('invalid-key'),
            'key_identifier' => 'sk-invalid****',
            'is_valid' => false, // Invalid key
            'is_active' => true,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/models/available');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data.providers'); // Invalid keys should not be returned
    }

    /**
     * Test available models with only inactive API keys
     */
    public function test_get_available_models_with_only_inactive_keys(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Inactive Key',
            'encrypted_api_key' => encrypt('inactive-key'),
            'key_identifier' => 'sk-inactive****',
            'is_valid' => true,
            'is_active' => false, // Inactive key
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/models/available');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'data.providers'); // Inactive keys should not be returned
    }

    /**
     * Test available models with multiple providers
     */
    public function test_get_available_models_with_multiple_providers(): void
    {
        $user = User::factory()->create();
        $provider1 = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
        ]);
        $provider2 = AIProvider::factory()->create([
            'name' => 'deepseek',
            'display_name' => 'DeepSeek',
        ]);

        $model1 = AIModel::factory()->create([
            'provider_id' => $provider1->id,
            'model_name' => 'gpt-4',
            'display_name' => 'GPT-4',
            'is_active' => true,
        ]);

        $model2 = AIModel::factory()->create([
            'provider_id' => $provider2->id,
            'model_name' => 'deepseek-chat',
            'display_name' => 'DeepSeek Chat',
            'is_active' => true,
        ]);

        $apiKey1 = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider1->id,
            'key_name' => 'OpenAI Key',
            'encrypted_api_key' => encrypt('openai-key'),
            'key_identifier' => 'sk-openai****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $apiKey2 = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider2->id,
            'key_name' => 'DeepSeek Key',
            'encrypted_api_key' => encrypt('deepseek-key'),
            'key_identifier' => 'sk-deepseek****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        // Create model access records
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey1->id,
            'model_id' => $model1->id,
            'is_enabled' => true,
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey2->id,
            'model_id' => $model2->id,
            'is_enabled' => true,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/models/available');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.providers');

        // Check that both providers are returned
        $providerNames = collect($response->json('data.providers'))->pluck('provider_name')->toArray();
        $this->assertContains('openai', $providerNames);
        $this->assertContains('deepseek', $providerNames);
    }

    /**
     * Test available models without authentication
     */
    public function test_get_available_models_fails_without_authentication(): void
    {
        $response = $this->getJson('/api/v1/models/available');

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test available models response structure with null values
     */
    public function test_get_available_models_response_with_null_values(): void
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
            'key_name' => 'Test Key',
            'encrypted_api_key' => encrypt('test-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'model_id' => $model->id,
            'is_enabled' => true,
            'usage_count' => 0,
            'last_used_at' => null, // Never used
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/models/available');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.providers.0.api_keys.0.models.0.last_used_at', null);
    }
}
