<?php

namespace Database\Factories;

use App\Models\UserModelAccess;
use App\Models\UserApiKey;
use App\Models\AIModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserModelAccess>
 */
class UserModelAccessFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = UserModelAccess::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_api_key_id' => UserApiKey::factory(),
            'model_id' => AIModel::factory(),
            'is_enabled' => true,
            'last_used_at' => fake()->dateTime(),
            'usage_count' => fake()->numberBetween(0, 100),
        ];
    }
}
