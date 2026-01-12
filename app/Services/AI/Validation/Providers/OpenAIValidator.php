<?php

namespace App\Services\AI\Validation\Providers;

use App\Services\AI\Validation\ApiKeyValidationServiceInterface;
use App\Services\AI\Validation\ValidationResult;
use App\Services\AI\Validation\ModelCollection;
use App\Services\AI\Validation\ModelInfo;
use Illuminate\Support\Facades\Http;

class OpenAIValidator implements ApiKeyValidationServiceInterface
{
    private const VALIDATION_ENDPOINT = 'https://api.openai.com/v1/models';
    private const TEST_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    public function validateApiKey(string $apiKey, array $providerConfig): ValidationResult
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
            ])->timeout(10)->get(self::VALIDATION_ENDPOINT);

            if ($response->successful()) {
                return new ValidationResult(
                    isValid: true,
                    metadata: [
                        'organization' => $response->json('organization'),
                        'account_type' => $response->json('account_type'),
                    ]
                );
            }

            return new ValidationResult(
                isValid: false,
                errorMessage: $this->parseErrorMessage($response)
            );

        } catch (\Exception $e) {
            return new ValidationResult(
                isValid: false,
                errorMessage: 'Connection failed: ' . $e->getMessage()
            );
        }
    }

    public function getAvailableModels(string $apiKey, array $providerConfig): ModelCollection
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
            ])->timeout(15)->get(self::VALIDATION_ENDPOINT);

            if (!$response->successful()) {
                return new ModelCollection(
                    models: [],
                    errorMessage: $this->parseErrorMessage($response)
                );
            }

            $models = collect($response->json('data', []))
                ->filter(fn($model) => str_starts_with($model['id'], 'gpt-'))
                ->map(fn($model) => new ModelInfo(
                    id: $model['id'],
                    name: $model['id'],
                    maxTokens: $model['max_tokens'] ?? null,
                    capabilities: $this->getModelCapabilities($model['id'])
                ))
                ->values()
                ->toArray();

            return new ModelCollection(models: $models);

        } catch (\Exception $e) {
            return new ModelCollection(
                models: [],
                errorMessage: 'Failed to fetch models: ' . $e->getMessage()
            );
        }
    }

    public function testModelAccess(string $apiKey, string $model, array $providerConfig): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
            ])->timeout(10)->post(self::TEST_ENDPOINT, [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => 'test']
                ],
                'max_tokens' => 1
            ]);

            return $response->successful();

        } catch (\Exception $e) {
            return false;
        }
    }

    private function parseErrorMessage($response): string
    {
        $data = $response->json();

        return match($response->status()) {
            401 => 'Invalid API key',
            429 => 'Rate limit exceeded',
            403 => $data['error']['message'] ?? 'Access forbidden',
            default => $data['error']['message'] ?? 'Unknown error'
        };
    }

    private function getModelCapabilities(string $model): array
    {
        // Define capabilities based on model
        return match($model) {
            'gpt-4o', 'gpt-4o-mini' => ['text', 'translation'],
            'gpt-4-turbo' => ['text', 'translation', 'analysis'],
            default => ['text']
        };
    }
}
