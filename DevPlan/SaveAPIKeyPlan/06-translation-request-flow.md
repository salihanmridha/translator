# Translation Request Flow with Model Selection

## Overview
This document outlines the complete flow for processing translation requests, from user input to final response, including model selection, API calls, and error handling.

## Translation Request Flow Diagram

```mermaid
graph TD
    A[User submits translation request] --> B[Validate request parameters]
    B --> C{Parameters valid?}
    C -->|No| D[Return validation error]
    C -->|Yes| E[Check user authentication]
    E --> F{User authenticated?}
    F -->|No| G[Return 401 Unauthorized]
    F -->|Yes| H[Verify model access permissions]
    H --> I{User can use model?}
    I -->|No| J[Return 403 Forbidden]
    I -->|Yes| K[Check API key validity]
    K --> L{API key valid?}
    L -->|No| M[Return 403 Forbidden]
    L -->|Yes| N[Track initial request]
    N --> O[Prepare translation payload]
    O --> P[Call AI provider API]
    P --> Q{API call successful?}
    Q -->|No| R[Handle API error]
    R --> S[Update request with error]
    Q -->|Yes| T[Process translation response]
    T --> U[Extract actual token usage]
    U --> V[Calculate actual cost]
    V --> W[Update request with usage data]
    W --> X[Return translation result]
    X --> Y[Log usage analytics]
```

## Translation Service Implementation

### 1. Translation Service Interface

```php
namespace App\Services\AI\Translation;

interface TranslationServiceInterface
{
    /**
     * Process a translation request
     */
    public function translate(TranslationRequest $request): TranslationResponse;
    
    /**
     * Get available translation models for user
     */
    public function getAvailableModels(int $userId): Collection;
    
    /**
     * Estimate translation cost
     */
    public function estimateCost(CostEstimationRequest $request): CostEstimationResponse;
}
```

### 2. Translation Request and Response Objects

```php
class TranslationRequest
{
    public function __construct(
        public readonly int $userId,
        public readonly int $userApiKeyId,
        public readonly int $modelId,
        public readonly string $sourceLanguage,
        public readonly string $targetLanguage,
        public readonly string $text,
        public readonly ?array $options = []
    ) {}
}

class TranslationResponse
{
    public function __construct(
        public readonly bool $success,
        public readonly ?string $translatedText = null,
        public readonly ?array $metadata = null,
        public readonly ?string $errorMessage = null,
        public readonly ?int $requestId = null
    ) {}
}

class CostEstimationRequest
{
    public function __construct(
        public readonly int $modelId,
        public readonly string $text,
        public readonly string $sourceLanguage,
        public readonly string $targetLanguage
    ) {}
}

class CostEstimationResponse
{
    public function __construct(
        public readonly float $estimatedCost,
        public readonly int $estimatedInputTokens,
        public readonly int $estimatedOutputTokens,
        public readonly array $modelInfo
    ) {}
}
```

### 3. Translation Service Implementation

```php
namespace App\Services\AI\Translation;

class TranslationService implements TranslationServiceInterface
{
    public function __construct(
        private readonly ModelPermissionService $permissionService,
        private readonly UsageTrackingService $usageTracker,
        private readonly CostCalculationService $costCalculator,
        private readonly ProviderFactory $providerFactory,
        private readonly Logger $logger,
        private readonly CacheManager $cache
    ) {}
    
    public function translate(TranslationRequest $request): TranslationResponse
    {
        try {
            // 1. Validate request parameters
            $validationResult = $this->validateRequest($request);
            if (!$validationResult->isValid) {
                return new TranslationResponse(
                    success: false,
                    errorMessage: $validationResult->errorMessage
                );
            }
            
            // 2. Check permissions
            if (!$this->permissionService->canUseModel($request->userId, $request->userApiKeyId, $request->modelId)) {
                $errorMessage = $this->permissionService->getPermissionError(
                    $request->userId, 
                    $request->userApiKeyId, 
                    $request->modelId
                );
                
                return new TranslationResponse(
                    success: false,
                    errorMessage: $errorMessage
                );
            }
            
            // 3. Get model and API key information
            $model = AIModel::findOrFail($request->modelId);
            $userApiKey = UserApiKey::with('provider')
                ->where('id', $request->userApiKeyId)
                ->where('user_id', $request->userId)
                ->firstOrFail();
            
            // 4. Track initial request
            $translationRequest = $this->usageTracker->trackTranslationRequest(
                new TranslationRequestData(
                    userId: $request->userId,
                    userApiKeyId: $request->userApiKeyId,
                    modelId: $request->modelId,
                    sourceLanguage: $request->sourceLanguage,
                    targetLanguage: $request->targetLanguage,
                    sourceText: $request->text,
                    sourceTextLength: strlen($request->text)
                )
            );
            
            // 5. Prepare translation payload
            $payload = $this->prepareTranslationPayload($request, $model);
            
            // 6. Make API call to provider
            $startTime = microtime(true);
            $providerResponse = $this->callProviderAPI($userApiKey, $model, $payload);
            $responseTime = (int) ((microtime(true) - $startTime) * 1000);
            
            // 7. Process response
            if (!$providerResponse->isSuccessful) {
                $this->handleAPIError($translationRequest, $providerResponse);
                return new TranslationResponse(
                    success: false,
                    errorMessage: $providerResponse->errorMessage
                );
            }
            
            // 8. Extract usage data and calculate cost
            $actualUsage = $this->extractUsageData($providerResponse, $responseTime);
            
            // 9. Update request with actual usage
            $this->usageTracker->updateRequestUsage($translationRequest->id, $actualUsage);
            
            // 10. Return successful response
            return new TranslationResponse(
                success: true,
                translatedText: $providerResponse->translatedText,
                metadata: [
                    'request_id' => $translationRequest->id,
                    'model_used' => $model->display_name,
                    'usage' => [
                        'input_tokens' => $actualUsage->inputTokens,
                        'output_tokens' => $actualUsage->outputTokens,
                        'estimated_cost' => $translationRequest->estimated_cost,
                        'actual_cost' => $actualUsage->actualCost
                    ],
                    'performance' => [
                        'response_time_ms' => $responseTime
                    ]
                ]
            );
            
        } catch (\Exception $e) {
            $this->logger->error('Translation request failed', [
                'user_id' => $request->userId,
                'model_id' => $request->modelId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return new TranslationResponse(
                success: false,
                errorMessage: 'An unexpected error occurred. Please try again.'
            );
        }
    }
    
    public function getAvailableModels(int $userId): Collection
    {
        $cacheKey = "available_models:{$userId}";
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return collect($cached);
        }
        
        // Get all user API keys
        $userApiKeys = UserApiKey::with(['provider', 'modelAccess.model'])
            ->where('user_id', $userId)
            ->where('is_valid', true)
            ->where('is_active', true)
            ->get();
        
        $availableModels = collect();
        
        foreach ($userApiKeys as $apiKey) {
            foreach ($apiKey->modelAccess as $modelAccess) {
                if ($modelAccess->is_enabled && $modelAccess->model->is_active) {
                    $availableModels->push([
                        'api_key_id' => $apiKey->id,
                        'api_key_name' => $apiKey->key_name,
                        'key_identifier' => $apiKey->key_identifier,
                        'provider' => [
                            'id' => $apiKey->provider->id,
                            'name' => $apiKey->provider->name,
                            'display_name' => $apiKey->provider->display_name
                        ],
                        'model' => [
                            'id' => $modelAccess->model->id,
                            'model_name' => $modelAccess->model->model_name,
                            'display_name' => $modelAccess->model->display_name,
                            'description' => $modelAccess->model->description,
                            'max_tokens' => $modelAccess->model->max_tokens,
                            'cost_per_input_token' => $modelAccess->model->cost_per_input_token,
                            'cost_per_output_token' => $modelAccess->model->cost_per_output_token,
                            'last_used_at' => $modelAccess->last_used_at,
                            'usage_count' => $modelAccess->usage_count
                        ]
                    ]);
                }
            }
        }
        
        // Cache for 10 minutes
        $this->cache->put($cacheKey, $availableModels->toArray(), now()->addMinutes(10));
        
        return $availableModels;
    }
    
    public function estimateCost(CostEstimationRequest $request): CostEstimationResponse
    {
        $model = AIModel::findOrFail($request->modelId);
        
        // Count input tokens
        $inputTokens = $this->tokenCounter->countTokens($request->text, $model->model_name);
        
        // Estimate output tokens (typically 50% of input for translation)
        $outputTokens = (int) ($inputTokens * 0.5);
        
        // Calculate estimated cost
        $estimatedCost = $this->costCalculator->estimateCost($model, $inputTokens, $outputTokens);
        
        return new CostEstimationResponse(
            estimatedCost: $estimatedCost,
            estimatedInputTokens: $inputTokens,
            estimatedOutputTokens: $outputTokens,
            modelInfo: [
                'id' => $model->id,
                'model_name' => $model->model_name,
                'display_name' => $model->display_name,
                'cost_per_input_token' => $model->cost_per_input_token,
                'cost_per_output_token' => $model->cost_per_output_token
            ]
        );
    }
    
    private function validateRequest(TranslationRequest $request): ValidationResult
    {
        // Check required fields
        if (empty($request->text)) {
            return new ValidationResult(false, 'Text cannot be empty');
        }
        
        if (empty($request->sourceLanguage) || empty($request->targetLanguage)) {
            return new ValidationResult(false, 'Source and target languages are required');
        }
        
        if ($request->sourceLanguage === $request->targetLanguage) {
            return new ValidationResult(false, 'Source and target languages must be different');
        }
        
        // Check text length
        if (strlen($request->text) > 10000) {
            return new ValidationResult(false, 'Text too long. Maximum 10,000 characters allowed.');
        }
        
        // Validate language codes
        $supportedLanguages = $this->getSupportedLanguages();
        if (!in_array($request->sourceLanguage, $supportedLanguages)) {
            return new ValidationResult(false, 'Unsupported source language');
        }
        
        if (!in_array($request->targetLanguage, $supportedLanguages)) {
            return new ValidationResult(false, 'Unsupported target language');
        }
        
        return new ValidationResult(true);
    }
    
    private function prepareTranslationPayload(TranslationRequest $request, AIModel $model): array
    {
        $basePayload = [
            'model' => $model->model_name,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $this->getSystemPrompt($request->sourceLanguage, $request->targetLanguage)
                ],
                [
                    'role' => 'user',
                    'content' => $request->text
                ]
            ],
            'max_tokens' => min($model->max_tokens ?? 4000, strlen($request->text) * 2),
            'temperature' => $request->options['temperature'] ?? 0.3
        ];
        
        // Add model-specific options
        return $this->addModelSpecificOptions($basePayload, $model, $request->options);
    }
    
    private function getSystemPrompt(string $sourceLanguage, string $targetLanguage): string
    {
        return "You are a professional translator. Translate the following text from {$sourceLanguage} to {$targetLanguage}. " .
               "Provide only the translation without any additional commentary or explanations. " .
               "Maintain the original tone, style, and formatting as much as possible.";
    }
    
    private function addModelSpecificOptions(array $payload, AIModel $model, array $options): array
    {
        // Add model-specific options based on provider
        return match($model->provider->name) {
            'openai' => $this->addOpenAIOptions($payload, $options),
            'deepseek' => $this->addDeepSeekOptions($payload, $options),
            'gemini' => $this->addGeminiOptions($payload, $options),
            default => $payload
        };
    }
    
    private function callProviderAPI(UserApiKey $apiKey, AIModel $model, array $payload): ProviderResponse
    {
        $provider = $this->providerFactory->create($model->provider->name);
        
        // Decrypt API key
        $decryptedKey = decrypt($apiKey->encrypted_api_key);
        
        // Make API call
        return $provider->translate($decryptedKey, $payload);
    }
    
    private function extractUsageData(ProviderResponse $response, int $responseTime): ActualUsageData
    {
        return new ActualUsageData(
            inputTokens: $response->inputTokens ?? 0,
            outputTokens: $response->outputTokens ?? 0,
            actualCost: $response->calculatedCost ?? 0.0,
            responseTimeMs: $responseTime,
            status: $response->isSuccessful ? 'completed' : 'failed',
            errorMessage: $response->errorMessage
        );
    }
    
    private function handleAPIError(TranslationRequest $request, ProviderResponse $response): void
    {
        $this->usageTracker->updateRequestUsage($request->id, new ActualUsageData(
            inputTokens: 0,
            outputTokens: 0,
            actualCost: 0.0,
            responseTimeMs: 0,
            status: 'failed',
            errorMessage: $response->errorMessage
        ));
        
        $this->logger->warning('Provider API call failed', [
            'request_id' => $request->id,
            'error' => $response->errorMessage,
            'error_code' => $response->errorCode
        ]);
    }
    
    private function getSupportedLanguages(): array
    {
        // This could be from database or configuration
        return ['en', 'es', 'fr', 'de', 'it', 'pt', 'ru', 'zh', 'ja', 'ko', 'ar'];
    }
}
```

## Provider Abstraction

### 1. Provider Interface

```php
namespace App\Services\AI\Providers;

interface AIProviderInterface
{
    /**
     * Translate text using provider API
     */
    public function translate(string $apiKey, array $payload): ProviderResponse;
    
    /**
     * Validate API key
     */
    public function validateKey(string $apiKey): ValidationResult;
    
    /**
     * Get available models
     */
    public function getModels(string $apiKey): array;
}
```

### 2. Provider Response Object

```php
class ProviderResponse
{
    public function __construct(
        public readonly bool $isSuccessful,
        public readonly ?string $translatedText = null,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public readonly ?float $calculatedCost = null,
        public readonly ?string $errorMessage = null,
        public readonly ?string $errorCode = null,
        public readonly ?array $rawResponse = null
    ) {}
}
```

### 3. OpenAI Provider Implementation

```php
namespace App\Services\AI\Providers;

class OpenAIProvider implements AIProviderInterface
{
    private const API_BASE = 'https://api.openai.com/v1';
    
    public function translate(string $apiKey, array $payload): ProviderResponse
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json'
            ])->timeout(30)
            ->post(self::API_BASE . '/chat/completions', $payload);
            
            if (!$response->successful()) {
                return new ProviderResponse(
                    isSuccessful: false,
                    errorMessage: $this->parseErrorMessage($response),
                    errorCode: $response->status(),
                    rawResponse: $response->json()
                );
            }
            
            $data = $response->json();
            
            return new ProviderResponse(
                isSuccessful: true,
                translatedText: $data['choices'][0]['message']['content'] ?? null,
                inputTokens: $data['usage']['prompt_tokens'] ?? null,
                outputTokens: $data['usage']['completion_tokens'] ?? null,
                rawResponse: $data
            );
            
        } catch (\Exception $e) {
            return new ProviderResponse(
                isSuccessful: false,
                errorMessage: 'Network error: ' . $e->getMessage()
            );
        }
    }
    
    public function validateKey(string $apiKey): ValidationResult
    {
        // Implementation similar to validation service
    }
    
    public function getModels(string $apiKey): array
    {
        // Implementation similar to validation service
    }
    
    private function parseErrorMessage($response): string
    {
        $data = $response->json();
        
        return match($response->status()) {
            401 => 'Invalid API key',
            429 => 'Rate limit exceeded',
            500 => 'Provider server error',
            default => $data['error']['message'] ?? 'Unknown error'
        };
    }
}
```

## Translation Controller

### 1. API Controller Implementation

```php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TranslationRequest;
use App\Services\AI\Translation\TranslationService;
use App\Services\AI\Translation\CostEstimationRequest;

class TranslationController extends Controller
{
    public function __construct(
        private readonly TranslationService $translationService
    ) {}
    
    public function translate(App\Http\Requests\TranslationRequest $request)
    {
        $translationRequest = new \App\Services\AI\Translation\TranslationRequest(
            userId: $request->user()->id,
            userApiKeyId: $request->input('user_api_key_id'),
            modelId: $request->input('model_id'),
            sourceLanguage: $request->input('source_language'),
            targetLanguage: $request->input('target_language'),
            text: $request->input('text'),
            options: $request->only(['temperature', 'max_tokens'])
        );
        
        $response = $this->translationService->translate($translationRequest);
        
        if ($response->success) {
            return response()->json([
                'success' => true,
                'data' => [
                    'request_id' => $response->requestId,
                    'translated_text' => $response->translatedText,
                    'metadata' => $response->metadata
                ]
            ]);
        }
        
        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'TRANSLATION_FAILED',
                'message' => $response->errorMessage
            ]
        ], 422);
    }
    
    public function estimateCost(Request $request)
    {
        $validated = $request->validate([
            'model_id' => 'required|exists:ai_models,id',
            'text' => 'required|string|max:10000',
            'source_language' => 'required|string',
            'target_language' => 'required|string'
        ]);
        
        $estimationRequest = new CostEstimationRequest(
            modelId: $validated['model_id'],
            text: $validated['text'],
            sourceLanguage: $validated['source_language'],
            targetLanguage: $validated['target_language']
        );
        
        $response = $this->translationService->estimateCost($estimationRequest);
        
        return response()->json([
            'success' => true,
            'data' => [
                'estimated_cost' => $response->estimatedCost,
                'estimated_input_tokens' => $response->estimatedInputTokens,
                'estimated_output_tokens' => $response->estimatedOutputTokens,
                'model_info' => $response->modelInfo
            ]
        ]);
    }
    
    public function getAvailableModels(Request $request)
    {
        $models = $this->translationService->getAvailableModels($request->user()->id);
        
        return response()->json([
            'success' => true,
            'data' => $models
        ]);
    }
}
```

## Error Handling and Retry Logic

### 1. Retry Service

```php
namespace App\Services\AI\Translation;

class RetryService
{
    public function executeWithRetry(callable $operation, int $maxRetries = 3): mixed
    {
        $attempt = 0;
        
        while ($attempt < $maxRetries) {
            try {
                return $operation();
            } catch (\Exception $e) {
                $attempt++;
                
                if ($attempt >= $maxRetries || !$this->shouldRetry($e)) {
                    throw $e;
                }
                
                $delay = $this->calculateDelay($attempt);
                usleep($delay * 1000); // Convert to microseconds
            }
        }
        
        throw new \RuntimeException('Max retries exceeded');
    }
    
    private function shouldRetry(\Exception $e): bool
    {
        // Retry on network errors and 5xx server errors
        return $e instanceof \Illuminate\Http\Client\ConnectionException ||
               str_contains($e->getMessage(), 'timeout') ||
               (isset($e->response) && $e->response->status() >= 500);
    }
    
    private function calculateDelay(int $attempt): int
    {
        // Exponential backoff with jitter
        $baseDelay = 1000; // 1 second
        $maxDelay = 10000; // 10 seconds
        
        $delay = min($baseDelay * pow(2, $attempt - 1), $maxDelay);
        
        // Add jitter to prevent thundering herd
        return $delay + random_int(0, 500);
    }
}
```

## Performance Optimizations

### 1. Request Queuing
- Queue long translations for background processing
- Implement priority queues for different user tiers
- Use Redis for high-performance queuing

### 2. Connection Pooling
- Reuse HTTP connections for same provider
- Implement connection timeouts and retries
- Use async requests where possible

### 3. Response Caching
- Cache identical translation requests
- Implement TTL based on text length and languages
- Use content-based cache keys

### 4. Load Balancing
- Distribute requests across multiple API keys
- Implement provider failover
- Monitor provider performance and route accordingly

## Monitoring and Analytics

### 1. Performance Metrics
- Track response times per provider/model
- Monitor success rates and error patterns
- Alert on performance degradation

### 2. Usage Analytics
- Track translation volume by language pair
- Monitor model popularity and usage patterns
- Analyze cost efficiency metrics

### 3. Quality Assurance
- Implement translation quality scoring
- Track user feedback and satisfaction
- Monitor for abuse or misuse patterns
