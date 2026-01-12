<?php

namespace Tests\Feature\ApiKey;

use Tests\TestCase;
use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIProvider;
use App\Models\UserModelAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DeleteApiKeyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful API key deletion
     */
    public function test_user_can_delete_api_key_successfully(): void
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

        // Create some model access records
        UserModelAccess::factory()->count(3)->create([
            'user_api_key_id' => $apiKey->id,
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
            ])
            ->assertJson([
                'success' => true,
                'message' => 'API key deleted successfully',
            ]);

        // Verify API key was deleted from database
        $this->assertDatabaseMissing('user_api_keys', [
            'id' => $apiKey->id,
        ]);

        // Verify related model access records were deleted (cascade delete)
        $this->assertDatabaseMissing('user_model_access', [
            'user_api_key_id' => $apiKey->id,
        ]);
    }

    /**
     * Test deletion fails with non-existent key
     */
    public function test_delete_fails_with_non_existent_key(): void
    {
        $user = User::factory()->create();

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->deleteJson('/api/v1/keys/999999');

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);
    }

    /**
     * Test deletion fails with key owned by different user
     */
    public function test_delete_fails_with_key_owned_by_different_user(): void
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
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'API key not found',
            ]);

        // Verify API key still exists in database
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
            'user_id' => $user1->id,
        ]);
    }

    /**
     * Test deletion of API key with usage history
     */
    public function test_delete_api_key_with_usage_history(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Used API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => true,
            'is_active' => true,
            'usage_count' => 150,
            'created_at' => now()->subMonths(2),
        ]);

        // Create model access with usage history
        UserModelAccess::factory()->create([
            'user_api_key_id' => $apiKey->id,
            'usage_count' => 75,
            'last_used_at' => now()->subHours(2),
            'created_at' => now()->subMonths(1),
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'API key deleted successfully',
            ]);

        // Verify API key and related records were deleted
        $this->assertDatabaseMissing('user_api_keys', [
            'id' => $apiKey->id,
        ]);

        $this->assertDatabaseMissing('user_model_access', [
            'user_api_key_id' => $apiKey->id,
        ]);
    }

    /**
     * Test deletion of inactive API key
     */
    public function test_delete_inactive_api_key(): void
    {
        $user = User::factory()->create();
        $provider = AIProvider::factory()->create();

        $apiKey = UserApiKey::factory()->create([
            'user_id' => $user->id,
            'provider_id' => $provider->id,
            'key_name' => 'Inactive API Key',
            'encrypted_api_key' => encrypt('test-api-key'),
            'key_identifier' => 'sk-test****',
            'is_valid' => false,
            'is_active' => false,
            'validation_error' => 'API key expired',
        ]);

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'API key deleted successfully',
            ]);

        // Verify API key was deleted
        $this->assertDatabaseMissing('user_api_keys', [
            'id' => $apiKey->id,
        ]);
    }

    /**
     * Test deletion without authentication
     */
    public function test_delete_fails_without_authentication(): void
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

        $response = $this->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Unauthenticated. Please login to continue.',
            ]);

        // Verify API key still exists
        $this->assertDatabaseHas('user_api_keys', [
            'id' => $apiKey->id,
        ]);
    }

    /**
     * Test deletion response structure
     */
    public function test_delete_response_structure(): void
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

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
            ]);
    }

    /**
     * Test deletion of API key with no model access records
     */
    public function test_delete_api_key_with_no_model_access(): void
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
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'API key deleted successfully',
            ]);

        // Verify API key was deleted
        $this->assertDatabaseMissing('user_api_keys', [
            'id' => $apiKey->id,
        ]);
    }

    /**
     * Test deletion cascades properly
     */
    public function test_delete_cascades_properly(): void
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

        // Create multiple model access records
        $modelAccessIds = [];
        for ($i = 0; $i < 5; $i++) {
            $modelAccess = UserModelAccess::factory()->create([
                'user_api_key_id' => $apiKey->id,
            ]);
            $modelAccessIds[] = $modelAccess->id;
        }

        $response = $this->withHeaders($this->getAuthHeaders($user->createToken('test-token')->plainTextToken))
            ->deleteJson("/api/v1/keys/{$apiKey->id}");

        $response->assertStatus(200);

        // Verify all model access records were deleted
        foreach ($modelAccessIds as $id) {
            $this->assertDatabaseMissing('user_model_access', [
                'id' => $id,
            ]);
        }

        // Verify API key was deleted
        $this->assertDatabaseMissing('user_api_keys', [
            'id' => $apiKey->id,
        ]);
    }
}
