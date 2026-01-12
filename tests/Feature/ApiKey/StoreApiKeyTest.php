<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\AIProvider;
use App\Models\AIModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

class StoreApiKeyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // HTTP fakes are set per-test as needed
    }

    /**
     * Helper to mock successful OpenAI API response
     */
    private function mockSuccessfulOpenAIResponse(): void
    {
        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'gpt-4o', 'object' => 'model'],
                    ['id' => 'gpt-4o-mini', 'object' => 'model'],
                ]
            ], 200),
        ]);
    }

    /**
     * Helper to mock failed OpenAI API response (invalid key)
     */
    private function mockFailedOpenAIResponse(): void
    {
        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'error' => [
                    'message' => 'Incorrect API key provided',
                    'type' => 'invalid_request_error',
                    'code' => 'invalid_api_key'
                ]
            ], 401),
        ]);
    }

    /**
     * Test successful API key storage
     */
    public function test_user_can_store_api_key_successfully(): void
    {
        $this->mockSuccessfulOpenAIResponse();
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'is_active' => true,
        ]);

        // Create models for the provider
        AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4o',
            'display_name' => 'GPT-4o',
            'is_active' => true,
        ]);

        $apiKeyData = [
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'api_key' => 'sk-test123456789',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);


        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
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
                    'available_models',
                    'created_at',
                ],
            ]);

        $this->assertDatabaseHas('user_api_keys', [
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'is_valid' => true,
            'is_active' => true,
        ]);
    }

    /**
     * Test API key storage with invalid provider
     */
    public function test_store_fails_with_invalid_provider(): void
    {
        $user = User::factory()->create();
        $apiKeyData = [
            'provider_id' => 999,
            'key_name' => 'My Test API Key',
            'api_key' => 'sk-test123456789',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['provider_id']);
    }

    /**
     * Test API key storage with missing required fields
     */
    public function test_store_fails_with_missing_required_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['provider_id', 'key_name', 'api_key']);
    }

    /**
     * Test API key storage with invalid API key
     */
    public function test_store_fails_with_invalid_api_key(): void
    {
        $this->mockFailedOpenAIResponse();

        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'is_active' => true,
        ]);


        $apiKeyData = [
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'api_key' => 'sk-invalid123',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
            ]);
    }

    /**
     * Test API key storage with duplicate key name
     */
    public function test_store_fails_with_duplicate_key_name(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        // Create existing API key
        $user->apiKeys()->create([
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'encrypted_api_key' => encrypt('existing-key'),
            'key_identifier' => 'sk-existing****',
            'is_valid' => true,
            'is_active' => true,
        ]);

        $apiKeyData = [
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'api_key' => 'sk-test123456789',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['key_name']);
    }

    /**
     * Test API key storage without authentication
     */
    public function test_store_fails_without_authentication(): void
    {
        $apiKeyData = [
            'provider_id' => 1,
            'key_name' => 'My Test API Key',
            'api_key' => 'sk-test123456789',
        ];

        $response = $this->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test API key storage with too long key name
     */
    public function test_store_fails_with_too_long_key_name(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKeyData = [
            'provider_id' => $provider->id,
            'key_name' => str_repeat('A', 101), // 101 characters
            'api_key' => 'sk-test123456789',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['key_name']);
    }

    /**
     * Test API key storage with too short API key
     */
    public function test_store_fails_with_too_short_api_key(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKeyData = [
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'api_key' => 'short', // 5 characters
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['api_key']);
    }

    /**
     * Test API key storage response structure
     */
    public function test_store_response_structure(): void
    {
        $this->mockSuccessfulOpenAIResponse();

        $user = User::factory()->create();
        $provider = AIProvider::factory()->create([
            'name' => 'openai',
            'display_name' => 'OpenAI',
            'is_active' => true,
        ]);

        // Create models that match the mocked response
        AIModel::factory()->create([
            'provider_id' => $provider->id,
            'model_name' => 'gpt-4o',
            'display_name' => 'GPT-4o',
            'is_active' => true,
        ]);

        $apiKeyData = [
            'provider_id' => $provider->id,
            'key_name' => 'My Test API Key',
            'api_key' => 'sk-test123456789',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->postJson('/api/v1/keys', $apiKeyData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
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
                    'available_models',
                    'created_at',
                ],
            ]);
    }
}
