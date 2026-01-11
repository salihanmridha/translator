<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\AIProvider;
use App\Models\AIModel;

class AIModelSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get provider IDs
        $openaiProvider = AIProvider::where('name', 'openai')->first();
        $deepseekProvider = AIProvider::where('name', 'deepseek')->first();
        $geminiProvider = AIProvider::where('name', 'gemini')->first();

        // OpenAI Models
        $openaiModels = [
            [
                'provider_id' => $openaiProvider->id,
                'model_name' => 'gpt-4o',
                'display_name' => 'GPT-4o',
                'description' => 'OpenAI\'s most capable model, great for complex translation tasks.',
                'model_type' => 'chat',
                'max_tokens' => 128000,
                'cost_per_input_token' => 0.000005,
                'cost_per_output_token' => 0.000015,
                'is_active' => true,
                'requires_special_access' => false,
            ],
            [
                'provider_id' => $openaiProvider->id,
                'model_name' => 'gpt-4o-mini',
                'display_name' => 'GPT-4o Mini',
                'description' => 'Smaller, faster version of GPT-4o for efficient translations.',
                'model_type' => 'chat',
                'max_tokens' => 128000,
                'cost_per_input_token' => 0.00000015,
                'cost_per_output_token' => 0.0000006,
                'is_active' => true,
                'requires_special_access' => false,
            ],
            [
                'provider_id' => $openaiProvider->id,
                'model_name' => 'gpt-4-turbo',
                'display_name' => 'GPT-4 Turbo',
                'description' => 'Previous generation model, still good for translation tasks.',
                'model_type' => 'chat',
                'max_tokens' => 4096,
                'cost_per_input_token' => 0.000003,
                'cost_per_output_token' => 0.000004,
                'is_active' => true,
                'requires_special_access' => false,
            ],
        ];

        // DeepSeek Models
        $deepseekModels = [
            [
                'provider_id' => $deepseekProvider->id,
                'model_name' => 'deepseek-chat',
                'display_name' => 'DeepSeek Chat',
                'description' => 'DeepSeek\'s conversational model optimized for dialogue and translation.',
                'model_type' => 'chat',
                'max_tokens' => 32768,
                'cost_per_input_token' => 0.00000014,
                'cost_per_output_token' => 0.00000028,
                'is_active' => true,
                'requires_special_access' => false,
            ],
            [
                'provider_id' => $deepseekProvider->id,
                'model_name' => 'deepseek-coder',
                'display_name' => 'DeepSeek Coder',
                'description' => 'DeepSeek model optimized for code generation and technical translations.',
                'model_type' => 'chat',
                'max_tokens' => 16384,
                'cost_per_input_token' => 0.00000014,
                'cost_per_output_token' => 0.00000028,
                'is_active' => true,
                'requires_special_access' => false,
            ],
        ];

        // Gemini Models
        $geminiModels = [
            [
                'provider_id' => $geminiProvider->id,
                'model_name' => 'gemini-1.5-pro',
                'display_name' => 'Gemini 1.5 Pro',
                'description' => 'Google\'s most advanced multimodal model with improved reasoning.',
                'model_type' => 'chat',
                'max_tokens' => 2097152,
                'cost_per_input_token' => 0.0000035,
                'cost_per_output_token' => 0.0000105,
                'is_active' => true,
                'requires_special_access' => false,
            ],
            [
                'provider_id' => $geminiProvider->id,
                'model_name' => 'gemini-1.5-flash',
                'display_name' => 'Gemini 1.5 Flash',
                'description' => 'Fast and efficient model for quick translation tasks.',
                'model_type' => 'chat',
                'max_tokens' => 1048576,
                'cost_per_input_token' => 0.000000075,
                'cost_per_output_token' => 0.0000003,
                'is_active' => true,
                'requires_special_access' => false,
            ],
            [
                'provider_id' => $geminiProvider->id,
                'model_name' => 'gemini-pro',
                'display_name' => 'Gemini Pro',
                'description' => 'Google\'s capable model for various tasks including translation.',
                'model_type' => 'chat',
                'max_tokens' => 32768,
                'cost_per_input_token' => 0.0000005,
                'cost_per_output_token' => 0.0000015,
                'is_active' => true,
                'requires_special_access' => false,
            ],
        ];

        // Insert models
        foreach ($openaiModels as $model) {
            AIModel::create($model);
        }

        foreach ($deepseekModels as $model) {
            AIModel::create($model);
        }

        foreach ($geminiModels as $model) {
            AIModel::create($model);
        }
    }
}
