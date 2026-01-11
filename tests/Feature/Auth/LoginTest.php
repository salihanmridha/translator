<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test successful user login.
     */
    public function test_user_can_login_successfully(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $loginData = [
            'email' => $user->email,
            'password' => 'Password123!',
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => [
                        'id',
                        'name',
                        'email',
                        'created_at',
                        'updated_at',
                    ],
                    'token',
                ],
            ]);

        $this->assertAuthenticatedAs($user);
    }

    /**
     * Test login with invalid credentials.
     */
    public function test_login_fails_with_invalid_credentials(): void
    {
        $user = User::factory()->create();

        $loginData = [
            'email' => $user->email,
            'password' => 'wrong-password',
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid credentials',
            ]);

        $this->assertGuest();
    }

    /**
     * Test login with non-existent email.
     */
    public function test_login_fails_with_non_existent_email(): void
    {
        $loginData = [
            'email' => 'nonexistent@example.com',
            'password' => 'Password123!',
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid credentials',
            ]);

        $this->assertGuest();
    }

    /**
     * Test login with missing email.
     */
    public function test_login_fails_with_missing_email(): void
    {
        $loginData = [
            'password' => 'Password123!',
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    /**
     * Test login with missing password.
     */
    public function test_login_fails_with_missing_password(): void
    {
        $user = User::factory()->create();

        $loginData = [
            'email' => $user->email,
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->assertGuest();
    }

    /**
     * Test login with invalid email format.
     */
    public function test_login_fails_with_invalid_email_format(): void
    {
        $loginData = [
            'email' => 'invalid-email-format',
            'password' => 'Password123!',
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    /**
     * Test login with remember flag true.
     */
    public function test_login_with_remember_true_creates_new_token(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        // Create initial token
        $user->createToken('Initial Token');

        $loginData = [
            'email' => $user->email,
            'password' => 'Password123!',
            'remember' => true,
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(200);

        // User should have 2 tokens (initial + new)
        $this->assertEquals(2, $user->tokens()->count());
    }

    /**
     * Test login with remember flag false.
     */
    public function test_login_with_remember_false_revokes_old_tokens(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        // Create initial token
        $user->createToken('Initial Token');

        $loginData = [
            'email' => $user->email,
            'password' => 'Password123!',
            'remember' => false,
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(200);

        // User should have only 1 token (old revoked, new created)
        $this->assertEquals(1, $user->tokens()->count());
    }

    /**
     * Test login returns correct response structure.
     */
    public function test_login_returns_correct_response_structure(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $loginData = [
            'email' => $user->email,
            'password' => 'Password123!',
        ];

        $response = $this->postJson('/api/v1/auth/login', $loginData);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Login successful',
            ])
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => [
                        'id',
                        'name',
                        'email',
                        'email_verified_at',
                        'created_at',
                        'updated_at',
                    ],
                    'token',
                ],
            ]);
    }
}
