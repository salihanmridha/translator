<?php

namespace Tests\Feature\User;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

class UpdatePasswordTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test updating user password successfully.
     */
    public function test_user_can_update_password_successfully(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Password updated successfully. Please login again.',
            ]);

        // Verify password was updated
        $user->refresh();
        $this->assertTrue(Hash::check('NewPassword456!', $user->password));

        // Verify all tokens were revoked
        $this->assertEquals(0, $user->tokens()->count());
    }

    /**
     * Test updating password fails without authentication.
     */
    public function test_update_password_fails_without_authentication(): void
    {
        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ];

        $response = $this->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test updating password with incorrect current password.
     */
    public function test_update_password_fails_with_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CorrectPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'IncorrectPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Current password is incorrect',
            ]);

        // Verify password was not updated
        $user->refresh();
        $this->assertTrue(Hash::check('CorrectPassword123!', $user->password));
    }

    /**
     * Test updating password with weak new password.
     */
    public function test_update_password_fails_with_weak_new_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Verify password was not updated
        $user->refresh();
        $this->assertTrue(Hash::check('OldPassword123!', $user->password));
    }

    /**
     * Test updating password with password mismatch.
     */
    public function test_update_password_fails_with_password_mismatch(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'DifferentPassword456!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Verify password was not updated
        $user->refresh();
        $this->assertTrue(Hash::check('OldPassword123!', $user->password));
    }

    /**
     * Test updating password with missing current password.
     */
    public function test_update_password_fails_with_missing_current_password(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);
    }

    /**
     * Test updating password with missing new password.
     */
    public function test_update_password_fails_with_missing_new_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /**
     * Test updating password with missing password confirmation.
     */
    public function test_update_password_fails_with_missing_password_confirmation(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /**
     * Test updating password with invalid token.
     */
    public function test_update_password_fails_with_invalid_token(): void
    {
        $headers = [
            'Authorization' => 'Bearer invalid-token',
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ];

        $response = $this->withHeaders($headers)
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Unauthenticated. Please login to continue.',
            ]);
    }

    /**
     * Test updating password returns correct response structure.
     */
    public function test_update_password_returns_correct_response_structure(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
            ])
            ->assertJson([
                'success' => true,
                'message' => 'Password updated successfully. Please login again.',
            ]);
    }

    /**
     * Test updating password with strong password requirements.
     */
    public function test_update_password_with_strong_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $updateData = [
            'current_password' => 'OldPassword123!',
            'password' => 'StrongPassword123!@#',
            'password_confirmation' => 'StrongPassword123!@#',
        ];

        $response = $this->withHeaders($this->getAuthHeaders($token))
            ->putJson('/api/v1/user/password', $updateData);

        $response->assertStatus(200);

        // Verify password was updated
        $user->refresh();
        $this->assertTrue(Hash::check('StrongPassword123!@#', $user->password));
    }
}
