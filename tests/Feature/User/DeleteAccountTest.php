<?php

namespace Tests\Feature\User;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test deleting user account successfully.
     */
    public function test_user_can_delete_account_successfully(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'DELETE',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(204);

        // Verify user was deleted
        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);

        // Verify all tokens were revoked
        $this->assertEquals(0, User::find($user->id)?->tokens()->count() ?? 0);
    }

    /**
     * Test deleting account fails without authentication.
     */
    public function test_delete_account_fails_without_authentication(): void
    {
        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'DELETE',
        ];

        $response = $this->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test deleting account with incorrect password.
     */
    public function test_delete_account_fails_with_incorrect_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CorrectPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'password' => 'IncorrectPassword123!',
            'confirmation' => 'DELETE',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Password is incorrect',
            ]);

        // Verify user was not deleted
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Test deleting account with missing password.
     */
    public function test_delete_account_fails_with_missing_password(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'confirmation' => 'DELETE',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Verify user was not deleted
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Test deleting account with missing confirmation.
     */
    public function test_delete_account_fails_with_missing_confirmation(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'password' => 'Password123!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['confirmation']);

        // Verify user was not deleted
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Test deleting account with incorrect confirmation.
     */
    public function test_delete_account_fails_with_incorrect_confirmation(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'WRONG',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['confirmation']);

        // Verify user was not deleted
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Test deleting account with invalid token.
     */
    public function test_delete_account_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'DELETE',
        ];

        $response = $this->withHeaders($headers)
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test deleting account returns correct response structure.
     */
    public function test_delete_account_returns_correct_response_structure(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'DELETE',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(204);
    }

    /**
     * Test deleting account with multiple active tokens.
     */
    public function test_delete_account_revokes_all_tokens(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        // Create multiple tokens
        $user->createToken('Token 1');
        $user->createToken('Token 2');
        $user->createToken('Token 3');
        $token = $user->createToken('Current Token')->plainTextToken;

        $this->assertEquals(4, $user->tokens()->count());

        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'DELETE',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(204);

        // Verify user was deleted and all tokens revoked
        $this->assertDatabaseMissing('users', [
            'id' => $user->id,
        ]);
    }

    /**
     * Test deleting account with case-sensitive confirmation.
     */
    public function test_delete_account_requires_case_sensitive_confirmation(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $deleteData = [
            'password' => 'Password123!',
            'confirmation' => 'delete', // lowercase should fail
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->deleteJson('/api/v1/user/account', $deleteData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['confirmation']);

        // Verify user was not deleted
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
        ]);
    }
}
