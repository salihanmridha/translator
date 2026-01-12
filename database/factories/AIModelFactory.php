<?php

namespace Database\Factories;

use App\Models\AIModel;
use App\Models\AIProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AIModel>
 */
class AIModelFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = AIModel::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_id' => AIProvider::factory(),
            'model_name' => fake()->randomElement(['gpt-4', 'gpt-4o-mini', 'gpt-3.5-turbo']),
            'display_name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'model_type' => fake()->randomElement(['text', 'chat']),
            'max_tokens' => fake()->numberBetween(1000, 32000),
            'cost_per_input_token' => fake()->randomFloat(0.00001, 0.001),
            'cost_per_output_token' => fake()->randomFloat(0.00001, 0.002),
            'is_active' => true,
            'requires_special_access' => false,
        ];
    }
}
