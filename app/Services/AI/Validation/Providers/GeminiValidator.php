<?php

namespace App\Services\AI\Validation\Providers;

use App\Services\AI\Validation\ApiKeyValidationServiceInterface;
use App\Services\AI\Validation\ValidationResult;
use App\Services\AI\Validation\ModelCollection;
use App\Services\AI\Validation\ModelInfo;
use Illuminate\Support\Facades\Http;

class GeminiValidator implements ApiKeyValidationServiceInterface
{
    private const VALIDATION_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models';

    public function validateApiKey(string $apiKey, array $providerConfig): ValidationResult
    {
        try {
            $response = Http::timeout(10)->get(self::VALIDATION_ENDPOINT, [
                'key' => $apiKey,
            ]);

            if ($response->successful()) {
                return new ValidationResult(
                    isValid: true,
                    metadata: [
                        'provider' => 'gemini',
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
            $response = Http::timeout(15)->get(self::VALIDATION_ENDPOINT, [
                'key' => $apiKey,
            ]);

            if (!$response->successful()) {
                return new ModelCollection(
                    models: [],
                    errorMessage: $this->parseErrorMessage($response)
                );
            }

            $models = collect($response->json('models', []))
                ->filter(fn($model) => str_contains($model['name'], 'gemini'))
                ->map(fn($model) => new ModelInfo(
                    id: $model['name'],
                    name: $model['name'],
                    maxTokens: $model['inputTokenLimit'] ?? null,
                    capabilities: ['text', 'translation']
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
            $response = Http::timeout(10)->post(
                "https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [
                        ['parts' => [['text' => 'test']]]
                    ]
                ]
            );

            return $response->successful();

        } catch (\Exception $e) {
            return false;
        }
    }

    private function parseErrorMessage($response): string
    {
        $data = $response->json();

        return match($response->status()) {
            400 => $data['error']['message'] ?? 'Invalid request',
            401, 403 => 'Invalid API key',
            429 => 'Rate limit exceeded',
            default => $data['error']['message'] ?? 'Unknown error'
        };
    }
}

