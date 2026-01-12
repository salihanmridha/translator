<?php

namespace Database\Factories;

use App\Models\UserApiKey;
use App\Models\User;
use App\Models\AIProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserApiKey>
 */
class UserApiKeyFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = UserApiKey::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider_id' => AIProvider::factory(),
            'key_name' => fake()->words(3, true),
            'encrypted_api_key' => encrypt('sk-' . fake()->sha256()),
            'key_identifier' => 'sk-' . fake()->lexify('????') . fake()->numberBetween(100, 999),
            'is_valid' => fake()->boolean(80), // 80% chance of being valid
            'last_validated_at' => fake()->dateTime(),
            'validation_error' => fake()->optional()->sentence(),
            'is_active' => true,
            'usage_count' => fake()->numberBetween(0, 100),
        ];
    }
}
