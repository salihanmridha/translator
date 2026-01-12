<?php

namespace Database\Factories;

use App\Models\AIProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AIProvider>
 */
class AIProviderFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = AIProvider::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['openai', 'deepseek', 'gemini', 'anthropic', 'cohere', 'mistral']),
            'display_name' => fake()->company(),
            'description' => fake()->sentence(),
            'api_base_url' => fake()->url(),
            'documentation_url' => fake()->url(),
            'is_active' => true,
            'validation_endpoint' => fake()->url(),
            'models_endpoint' => fake()->url(),
        ];
    }
}
