<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\AIProvider;

class AIProviderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $providers = [
            [
                'name' => 'openai',
                'display_name' => 'OpenAI',
                'description' => 'OpenAI provides powerful AI models for text generation and translation.',
                'api_base_url' => 'https://api.openai.com/v1',
                'documentation_url' => 'https://platform.openai.com/docs/api-reference',
                'validation_endpoint' => 'https://api.openai.com/v1/models',
                'models_endpoint' => 'https://api.openai.com/v1/models',
                'is_active' => true,
            ],
            [
                'name' => 'deepseek',
                'display_name' => 'DeepSeek',
                'description' => 'DeepSeek AI offers cost-effective models for text generation and translation.',
                'api_base_url' => 'https://api.deepseek.com/v1',
                'documentation_url' => 'https://platform.deepseek.com/api-docs/',
                'validation_endpoint' => 'https://api.deepseek.com/v1/models',
                'models_endpoint' => 'https://api.deepseek.com/v1/models',
                'is_active' => true,
            ],
            [
                'name' => 'gemini',
                'display_name' => 'Google Gemini',
                'description' => 'Google Gemini provides multimodal AI models for various tasks including translation.',
                'api_base_url' => 'https://generativelanguage.googleapis.com/v1',
                'documentation_url' => 'https://ai.google.dev/docs',
                'validation_endpoint' => 'https://generativelanguage.googleapis.com/v1/models',
                'models_endpoint' => 'https://generativelanguage.googleapis.com/v1/models',
                'is_active' => true,
            ],
        ];

        foreach ($providers as $provider) {
            AIProvider::create($provider);
        }
    }
}
