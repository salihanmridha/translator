<?php

namespace App\Services\AI\Validation;

use App\Models\AIProvider;
use App\Models\UserApiKey;
use App\Models\UserModelAccess;
use App\Models\AIModel;
use App\Services\AI\Validation\ValidationServiceFactory;
use App\Services\Security\ApiKeyEncryptionService;
use App\Services\Security\SecurityAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class ValidationOrchestrator
{
    public function __construct(
        private readonly ValidationServiceFactory $factory,
        private readonly ApiKeyEncryptionService $encryptionService,
        private readonly SecurityAuditService $auditService
    ) {}

    /**
     * Complete validation flow for a new API key
     */
    public function validateAndDiscoverModels(
        int $userId,
        int $providerId,
        string $apiKey,
        string $keyName
    ): array {
        // 1. Get provider configuration
        $provider = AIProvider::findOrFail($providerId);

        // 2. Create validator instance
        $validator = $this->factory->create($provider->name);

        // 3. Validate API key
        $validationResult = $validator->validateApiKey($apiKey, $provider->toArray());

        if (!$validationResult->isValid) {
            Log::warning('API key validation failed', [
                'user_id' => $userId,
                'provider' => $provider->name,
                'error' => $validationResult->errorMessage
            ]);

            throw new \Exception($validationResult->errorMessage);
        }

        // 4. Store encrypted API key
        $userApiKey = $this->storeApiKey($userId, $providerId, $apiKey, $keyName);

        // Log API key creation
        $this->auditService->logApiKeyAccess($userId, $userApiKey->id, 'api_key_created', [
            'provider_name' => $userApiKey->provider->name,
            'key_name' => $keyName
        ]);

        // 5. Discover available models
        $modelCollection = $validator->getAvailableModels($apiKey, $provider->toArray());

        if ($modelCollection->errorMessage) {
            Log::warning('Model discovery failed', [
                'user_api_key_id' => $userApiKey->id,
                'error' => $modelCollection->errorMessage
            ]);
        }

        // 6. Match discovered models with system-approved models
        $availableModels = $this->matchWithSystemModels($providerId, $modelCollection->models);

        // 7. Create user model access records
        $this->createModelAccessRecords($userApiKey->id, $availableModels);

        // 8. Cache the results
        $this->cacheValidationResults($userApiKey->id, $availableModels);

        return [
            'api_key' => $userApiKey,
            'available_models' => $availableModels,
            'validation_metadata' => $validationResult->metadata
        ];
    }

    /**
     * Revalidate existing API key
     */
    public function revalidateApiKey(int $userApiKeyId): ValidationResult
    {
        $userApiKey = UserApiKey::with('provider')->findOrFail($userApiKeyId);
        $validator = $this->factory->create($userApiKey->provider->name);

        // Decrypt API key for validation
        $apiKey = decrypt($userApiKey->encrypted_api_key);

        $result = $validator->validateApiKey($apiKey, $userApiKey->provider->toArray());

        // Update validation status
        $userApiKey->update([
            'is_valid' => $result->isValid,
            'last_validated_at' => now(),
            'validation_error' => $result->isValid ? null : $result->errorMessage
        ]);

        // Clear cache if invalid
        if (!$result->isValid) {
            Cache::forget("user_models:{$userApiKeyId}");
        }

        return $result;
    }

    private function storeApiKey(int $userId, int $providerId, string $apiKey, string $keyName): UserApiKey
    {
        // Generate key identifier for display
        $keyIdentifier = $this->encryptionService->generateKeyIdentifier($apiKey);

        return UserApiKey::create([
            'user_id' => $userId,
            'provider_id' => $providerId,
            'key_name' => $keyName,
            'encrypted_api_key' => $this->encryptionService->encryptApiKey($apiKey, $userId),
            'key_identifier' => $keyIdentifier,
            'is_valid' => true,
            'last_validated_at' => now()
        ]);
    }

    private function matchWithSystemModels(int $providerId, array $discoveredModels): array
    {
        $systemModels = AIModel::where('provider_id', $providerId)
            ->where('is_active', true)
            ->pluck('id', 'model_name')
            ->toArray();

        return collect($discoveredModels)
            ->filter(fn($model) => isset($systemModels[$model->name]))
            ->map(fn($model) => [
                'model_id' => $systemModels[$model->name],
                'model_info' => $model,
                'is_enabled' => true // Default to enabled
            ])
            ->values()
            ->toArray();
    }

    private function createModelAccessRecords(int $userApiKeyId, array $models): void
    {
        foreach ($models as $model) {
            UserModelAccess::create([
                'user_api_key_id' => $userApiKeyId,
                'model_id' => $model['model_id'],
                'is_enabled' => $model['is_enabled']
            ]);
        }
    }

    private function generateKeyIdentifier(string $apiKey): string
    {
        // Show first few and last few characters
        if (strlen($apiKey) <= 12) {
            return str_repeat('*', strlen($apiKey) - 4) . substr($apiKey, -4);
        }

        return substr($apiKey, 0, 8) . str_repeat('*', 8) . substr($apiKey, -4);
    }

    private function cacheValidationResults(int $userApiKeyId, array $models): void
    {
        Cache::put(
            "user_models:{$userApiKeyId}",
            $models,
            now()->addHours(24) // Cache for 24 hours
        );
    }
}
