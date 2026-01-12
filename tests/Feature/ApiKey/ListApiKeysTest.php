<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ListApiKeysTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful API key listing
     */
    public function test_user_can_list_api_keys_successfully(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        // Create multiple API keys
        $apiKeys = UserApiKey::factory()->count(3)->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key ' . fake()->unique()->randomNumber(),
            'encrypted_api_key' => encrypt('test-key-' . fake()->unique()->randomNumber()),
            'key_identifier' => 'sk-test****' . fake()->unique()->randomNumber(),
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => fake()->numberBetween(0, 100),
            'created_at' => now()->subDays(rand(1, 30)),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?per_page=2');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data',
                'meta' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ]);

        $this->assertEquals(2, $response->json('meta.per_page'));
        $this->assertEquals(3, $response->json('meta.total'));
    }

    /**
     * Test API key listing with pagination
     */
    public function test_api_key_listing_with_pagination(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        // Create 5 API keys for pagination testing
        UserApiKey::factory()->count(5)->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key ' . fake()->unique()->randomNumber(),
            'encrypted_api_key' => encrypt('test-key-' . fake()->unique()->randomNumber()),
            'key_identifier' => 'sk-test****' . fake()->unique()->randomNumber(),
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => fake()->numberBetween(0, 100),
            'created_at' => now()->subDays(rand(1, 30)),
        ]);

        // Test first page
        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?per_page=2&page=1');

        $response->assertStatus(200)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonCount(2, 'data');

        // Test second page
        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?per_page=2&page=2');

        $response->assertStatus(200)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 5)
            ->assertJsonCount(2, 'data');
    }

    /**
     * Test API key listing without authentication
     */
    public function test_list_fails_without_authentication(): void
    {
        $response = $this->getJson('/api/v1/keys');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test API key listing returns correct structure
     */
    public function test_list_response_structure(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key',
            'encrypted_api_key' => encrypt('test-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 10,
            'created_at' => now(),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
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
                        'usage_count',
                        'enabled_models_count',
                        'created_at',
                    ],
                ],
                'meta' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ]);
    }

    /**
     * Test API key listing with sorting
     */
    public function test_list_with_sorting(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        // Create API keys with distinct creation times
        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Key 1',
            'encrypted_api_key' => encrypt('test-key-1'),
            'key_identifier' => 'sk-test1****',
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now()->subDays(3), // oldest
        ]);

        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Key 2',
            'encrypted_api_key' => encrypt('test-key-2'),
            'key_identifier' => 'sk-test2****',
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now()->subDays(2), // middle
        ]);

        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Key 3',
            'encrypted_api_key' => encrypt('test-key-3'),
            'key_identifier' => 'sk-test3****',
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now()->subDays(1), // newest
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?sort_by=created_at&sort_direction=desc');

        $response->assertStatus(200);

        $data = $response->json('data');
        // With desc order, first item should be newer than second, second newer than third
        $this->assertGreaterThan($data[1]['created_at'], $data[0]['created_at']);
        $this->assertGreaterThan($data[2]['created_at'], $data[1]['created_at']);
    }

    /**
     * Test API key listing filters
     */
    public function test_list_with_provider_filter(): void
    {
        $user = User::factory()->create();
        $provider1 = AIProvider::factory()->create(['name' => 'openai']);
        $provider2 = AIProvider::factory()->create(['name' => 'deepseek']);

        // Create API keys for different providers
        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider1->id,
            'key_name' => 'OpenAI Key 1',
            'encrypted_api_key' => encrypt('openai-key-1'),
            'key_identifier' => 'sk-openai****',
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now()->subDays(5),
        ]);

        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider2->id,
            'key_name' => 'DeepSeek Key 1',
            'encrypted_api_key' => encrypt('deepseek-key-1'),
            'key_identifier' => 'sk-deepseek****',
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now()->subDays(3),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?provider_id=' . $provider1->id);

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.provider.name', 'openai');
    }

    /**
     * Test API key listing with active filter
     */
    public function test_list_with_active_filter(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        // Create API keys with different active status
        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Active Key',
            'encrypted_api_key' => encrypt('active-key'),
            'key_identifier' => 'sk-active****',
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now()->subDays(5),
        ]);

        UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Inactive Key',
            'encrypted_api_key' => encrypt('inactive-key'),
            'key_identifier' => 'sk-inactive****',
            'is_valid' => true,
            'is_active' => false,
            'created_at' => now()->subDays(3),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?is_active=true');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_active', true);
    }

    /**
     * Test API key listing with invalid per_page parameter
     */
    public function test_list_fails_with_invalid_per_page(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        UserApiKey::factory()->count(2)->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Test API Key ' . fake()->unique()->randomNumber(),
            'encrypted_api_key' => encrypt('test-key-' . fake()->unique()->randomNumber()),
            'key_identifier' => 'sk-test****' . fake()->unique()->randomNumber(),
            'is_valid' => true,
            'is_active' => true,
            'created_at' => now(),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys?per_page=101');

        $response->assertStatus(200)
            ->assertJsonPath('meta.per_page', 100); // Should cap at max per page (100)
    }

    /**
     * Test empty API key listing
     */
    public function test_empty_list(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->getJson('/api/v1/keys');

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }
}
