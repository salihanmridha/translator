<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;

class ValidateApiKeyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful API key validation
     */
    public function test_user_can_validate_api_key_successfully(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'validation_endpoint' => 'https://api.openai.com/v1/models',
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false,
            'validation_error' => 'Previous validation error',
            'last_validated_at' => now()->subDays(1),
        ]);

        // Mock the HTTP response for OpenAI validation
        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'object' => 'list',
                'data' => [
                    [
                        'id' => 'gpt-4',
                        'object' => 'model',
                        'created' => 1687882410,
                        'owned_by' => 'openai',
                    ],
                    [
                        'id' => 'gpt-4o-mini',
                        'object' => 'model',
                        'created' => 1687882410,
                        'owned_by' => 'openai',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'is_valid',
                    'last_validated_at',
                    'validation_error',
                ],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_valid', true)
            ->assertJsonPath('data.validation_error', null);

        // Verify database was updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'is_valid' => true,
            'validation_error' => null,
        ]);
    }

    /**
     * Test API key validation with invalid key
     */
    public function test_validation_fails_with_invalid_key(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'validation_endpoint' => 'https://api.openai.com/v1/models',
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Invalid API Key',
            'encrypted_api_key' => encrypt('invalid-api-key'),
            'key_identifier' => 'sk-invalid****',
            'is_valid' => true,
            'validation_error' => null,
            'last_validated_at' => now()->subDays(1),
        ]);

        // Mock the HTTP response for invalid API key
        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'error' => [
                    'message' => 'Invalid API key',
                    'type' => 'invalid_request_error',
                    'code' => 'invalid_api_key',
                ],
            ], 401),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_valid', false)
            ->assertJsonPath('data.validation_error', 'Invalid API key');

        // Verify database was updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'is_valid' => false,
            'validation_error' => 'Invalid API key',
        ]);
    }

    /**
     * Test validation fails with non-existent key
     */
    public function test_validation_fails_with_non_existent_key(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys/999999/validate');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test validation fails with key owned by different user
     */
    public function test_validation_fails_with_key_owned_by_different_user(): void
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
            ->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test validation with network error
     */
    public function test_validation_fails_with_network_error(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'validation_endpoint' => 'https://api.openai.com/v1/models',
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'validation_error' => null,
            'last_validated_at' => now()->subDays(1),
        ]);

        // Mock network error
        Http::fake([
            'api.openai.com/v1/models' => Http::response('', 500),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_valid', false);
            // validation_error message may vary based on the error type

        // Verify database was updated
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user->id,
            'is_valid' => false,
        ]);
    }

    /**
     * Test validation response structure
     */
    public function test_validation_response_structure(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'validation_endpoint' => 'https://api.openai.com/v1/models',
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false,
            'validation_error' => 'Previous error',
            'last_validated_at' => now()->subDays(1),
        ]);

        // Mock the HTTP response
        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'object' => 'list',
                'data' => [
                    [
                        'id' => 'gpt-4',
                        'object' => 'model',
                        'created' => 1687882410,
                        'owned_by' => 'openai',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'is_valid',
                    'last_validated_at',
                    'validation_error',
                ],
            ]);
    }

    /**
     * Test validation without authentication
     */
    public function test_validation_fails_without_authentication(): void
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

        $response = $this->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test validation with unsupported provider
     */
    public function test_validation_fails_with_unsupported_provider(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'unsupported-provider',
            'display_name' => 'Unsupported Provider',
        ]);

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false,
            'validation_error' => 'Previous error',
            'last_validated_at' => now()->subDays(1),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson("/api/v1/keys/{$apiKey->id}/validate");

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
            ]);
    }

    /**
     * Test validation updates last_validated_at timestamp
     */
    public function test_validation_updates_last_validated_at(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'validation_endpoint' => 'https://api.openai.com/v1/models',
        ]);

        $originalTimestamp = now()->subDays(1);
        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false,
            'validation_error' => 'Previous error',
            'last_validated_at' => $originalTimestamp,
        ]);

        // Mock the HTTP response
        Http::fake([
            'api.openai.com/v1/models' => Http::response([
                'object' => 'list',
                'data' => [],
            ], 200),
        ]);

        $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson("/api/v1/keys/{$apiKey->id}/validate")
            ->assertStatus(200);

        // Verify timestamp was updated
        $this->assertDatabaseMissing('user_api_keys', [
            'id' => $apiKey->id,
            'last_validated_at' => $originalTimestamp,
        ]);

        $updatedKey = UserApiKey::find($apiKey->id);
        $this->assertGreaterThan($originalTimestamp, $updatedKey->last_validated_at);
    }
}
