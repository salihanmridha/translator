# API Key Validation Service Architecture

## Overview
This document outlines the architecture for validating AI provider API keys and discovering available models. The service is designed to be extensible, secure, and efficient.

## Architecture Components

### 1. Validation Service Interface

```php
namespace App\Services\AI\Validation;

interface ApiKeyValidationServiceInterface
{
    /**
     * Validate an API key with the provider
     */
    public function validateApiKey(string $apiKey, array $providerConfig): ValidationResult;
    
    /**
     * Get available models for a valid API key
     */
    public function getAvailableModels(string $apiKey, array $providerConfig): ModelCollection;
    
    /**
     * Test model accessibility with API key
     */
    public function testModelAccess(string $apiKey, string $model, array $providerConfig): bool;
}
```

### 2. Validation Result Objects

```php
class ValidationResult
{
    public function __construct(
        public readonly bool $isValid,
        public readonly ?string $errorMessage = null,
        public readonly ?array $metadata = null
    ) {}
}

class ModelCollection
{
    public function __construct(
        public readonly array $models, // Array of ModelInfo objects
        public readonly ?string $errorMessage = null
    ) {}
}

class ModelInfo
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?int $maxTokens = null,
        public readonly ?array $capabilities = null
    ) {}
}
```

### 3. Provider-Specific Validators

#### 3.1 OpenAI Validator

```php
namespace App\Services\AI\Validation\Providers;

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
```

#### 3.2 DeepSeek Validator

```php
namespace App\Services\AI\Validation\Providers;

class DeepSeekValidator implements ApiKeyValidationServiceInterface
{
    private const VALIDATION_ENDPOINT = 'https://api.deepseek.com/v1/models';
    
    public function validateApiKey(string $apiKey, array $providerConfig): ValidationResult
    {
        // Implementation similar to OpenAI but with DeepSeek-specific endpoints
        // and error handling
    }
    
    // ... other methods
}
```

### 4. Validation Service Factory

```php
namespace App\Services\AI\Validation;

class ValidationServiceFactory
{
    private static array $validators = [
        'openai' => OpenAIValidator::class,
        'deepseek' => DeepSeekValidator::class,
        'gemini' => GeminiValidator::class,
    ];
    
    public static function create(string $provider): ApiKeyValidationServiceInterface
    {
        if (!isset(self::$validators[$provider])) {
            throw new \InvalidArgumentException("Unsupported provider: {$provider}");
        }
        
        $validatorClass = self::$validators[$provider];
        return app($validatorClass);
    }
    
    public static function registerValidator(string $provider, string $class): void
    {
        self::$validators[$provider] = $class;
    }
    
    public static function getSupportedProviders(): array
    {
        return array_keys(self::$validators);
    }
}
```

### 5. Validation Orchestrator

```php
namespace App\Services\AI\Validation;

class ValidationOrchestrator
{
    public function __construct(
        private readonly ValidationServiceFactory $factory,
        private readonly CacheManager $cache,
        private readonly Logger $logger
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
            $this->logger->warning('API key validation failed', [
                'user_id' => $userId,
                'provider' => $provider->name,
                'error' => $validationResult->errorMessage
            ]);
            
            throw new ApiKeyValidationException($validationResult->errorMessage);
        }
        
        // 4. Store encrypted API key
        $userApiKey = $this->storeApiKey($userId, $providerId, $apiKey, $keyName);
        
        // 5. Discover available models
        $modelCollection = $validator->getAvailableModels($apiKey, $provider->toArray());
        
        if ($modelCollection->errorMessage) {
            $this->logger->warning('Model discovery failed', [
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
            $this->cache->forget("user_models:{$userApiKeyId}");
        }
        
        return $result;
    }
    
    private function storeApiKey(int $userId, int $providerId, string $apiKey, string $keyName): UserApiKey
    {
        // Generate key identifier for display
        $keyIdentifier = $this->generateKeyIdentifier($apiKey);
        
        return UserApiKey::create([
            'user_id' => $userId,
            'provider_id' => $providerId,
            'key_name' => $keyName,
            'encrypted_api_key' => encrypt($apiKey),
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
            return validation-service-architecture.mdstr_repeat('*', strlen($apiKey) - 4) . substr($apiKey, -4);
        }
        
        return validation-service-architecture.mdsubstr($apiKey, 0, 8) . str_repeat('*', 8) . substr($apiKey, -4);
    }
    
    private function cacheValidationResults(int $userApiKeyId, array $models): void
    {
        $this->cache->put(
            "user_models:{$userApiKeyId}",
            $models,
            now()->addHours(24) // Cache for 24 hours
        );
    }
}
```

### 6. Validation Job for Background Processing

```php
namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use App\Services\AI\Validation\ValidationOrchestrator;

class ValidateApiKeyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;
    
    public int $timeout = 60; // 1 minute timeout
    public int $tries = 3;
    
    public function __construct(
        private readonly int $userId,
        private readonly int $providerId,
        private readonly string $apiKey,
        private readonly string $keyName
    ) {}
    
    public function handle(ValidationOrchestrator $orchestrator): void
    {
        try {
            $orchestrator->validateAndDiscoverModels(
                $this->userId,
                $this->providerId,
                $this->apiKey,
                $this->keyName
            );
        } catch (\Exception $e) {
            $this->fail($e);
        }
    }
    
    public function failed(\Throwable $exception): void
    {
        // Notify user of validation failure
        // Log the error for debugging
    }
}
```

## Caching Strategy

### 1. Validation Results Cache
- Cache validation results for 24 hours
- Key format: `validation:{provider}:{hash_of_key}`
- Store: validity status, error message, metadata

### 2. Available Models Cache
- Cache available models per API key
- Key format: `user_models:{user_api_key_id}`
- Store: list of accessible models with capabilities
- Invalidate on revalidation failure

### 3. Provider Status Cache
- Cache provider availability status
- Key format: `provider_status:{provider_id}`
- Store: is_available, last_check, error_message

## Error Handling

### 1. Validation Exceptions
```php
class ApiKeyValidationException extends \Exception
{
    public function __construct(string $message, public readonly array $context = [])
    {
        parent::__construct($message);
    }
}

class ModelDiscoveryException extends \Exception {}
class ProviderUnavailableException extends \Exception {}
```

### 2. Retry Strategy
- Exponential backoff for network failures
- Maximum 3 attempts for validation
- Queue failed validations for retry

## Security Considerations

1. **API Key Encryption**: All keys are encrypted using Laravel's encryption
2. **Key Identifier**: Only partial keys are shown to users
3. **Rate Limiting**: Validation requests are rate-limited per user
4. **Audit Logging**: All validation attempts are logged
5. **Timeout Protection**: Validation requests have strict timeouts
6. **Input Sanitization**: All inputs are validated before processing

## Performance Optimizations

1. **Async Validation**: Use jobs for background validation
2. **Connection Pooling**: Reuse HTTP connections for same provider
3. **Batch Operations**: Validate multiple models in single request when possible
4. **Smart Caching**: Cache results to avoid repeated validation
5. **Lazy Loading**: Only validate when user actually wants to use the key

## Monitoring & Alerting

1. **Success Rate Monitoring**: Track validation success rates per provider
2. **Performance Metrics**: Monitor validation response times
3. **Error Tracking**: Alert on unusual error patterns
4. **Usage Analytics**: Track which models are most popular
5. **Health Checks**: Regular provider availability checks
