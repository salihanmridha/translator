# Model Access Permission System Design

## Overview
This document outlines the permission system for managing user access to AI models based on their API keys. The system provides granular control over which models users can use with their API keys while maintaining security and flexibility.

## Permission Architecture

### 1. Permission Levels

#### 1.1 System Level (Admin Controlled)
- **Provider Status**: Which AI providers are enabled in the system
- **Model Availability**: Which specific models are available per provider
- **Model Restrictions**: Which models require special access (premium/restricted)

#### 1.2 User Level (User Controlled)
- **API Key Ownership**: Users can only use their own API keys
- **Model Selection**: Users can enable/disable available models per API key
- **Usage Limits**: Optional per-model usage quotas (if implemented)

#### 1.3 Runtime Level (System Enforced)
- **Key Validity**: Only valid API keys can be used
- **Model Access**: Only enabled models for valid keys can be used
- **Rate Limiting**: Prevent abuse and manage costs

### 2. Permission Checking Flow

```mermaid
graph TD
    A[Translation Request] --> B{User Authenticated?}
    B -->|No| C[Reject: 401 Unauthorized]
    B -->|Yes| D{API Key Exists?}
    D -->|No| E[Reject: 404 Not Found]
    D -->|Yes| F{API Key Valid?}
    F -->|No| G[Reject: 403 Forbidden]
    F -->|Yes| H{Model Enabled?}
    H -->|No| I[Reject: 403 Forbidden]
    H -->|Yes| J{Model Available?}
    J -->|No| K[Reject: 422 Unprocessable]
    J -->|Yes| L[Process Request]
```

### 3. Permission Service Implementation

#### 3.1 Permission Service Interface

```php
namespace App\Services\AI\Permissions;

interface ModelPermissionServiceInterface
{
    /**
     * Check if user can use specific model with their API key
     */
    public function canUseModel(int $userId, int $userApiKeyId, int $modelId): bool;
    
    /**
     * Get all available models for a user's API key
     */
    public function getAvailableModels(int $userId, int $userApiKeyId): Collection;
    
    /**
     * Enable/disable model access for user's API key
     */
    public function setModelAccess(int $userId, int $userApiKeyId, int $modelId, bool $enabled): bool;
    
    /**
     * Get permission errors for debugging
     */
    public function getPermissionError(int $userId, int $userApiKeyId, int $modelId): ?string;
}
```

#### 3.2 Permission Service Implementation

```php
namespace App\Services\AI\Permissions;

class ModelPermissionService implements ModelPermissionServiceInterface
{
    public function __construct(
        private readonly CacheManager $cache,
        private readonly Logger $logger
    ) {}
    
    public function canUseModel(int $userId, int $userApiKeyId, int $modelId): bool
    {
        // 1. Check cache first
        $cacheKey = "model_permission:{$userId}:{$userApiKeyId}:{$modelId}";
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return $cached;
        }
        
        // 2. Perform permission checks
        $canUse = $this->performPermissionChecks($userId, $userApiKeyId, $modelId);
        
        // 3. Cache result for 5 minutes
        $this->cache->put($cacheKey, $canUse, now()->addMinutes(5));
        
        return $canUse;
    }
    
    private function performPermissionChecks(int $userId, int $userApiKeyId, int $modelId): bool
    {
        // Check 1: User owns the API key
        $userApiKey = UserApiKey::where('id', $userApiKeyId)
            ->where('user_id', $userId)
            ->first();
            
        if (!$userApiKey) {
            $this->logger->warning('Permission denied: API key not found or not owned by user', [
                'user_id' => $userId,
                'api_key_id' => $userApiKeyId
            ]);
            return false;
        }
        
        // Check 2: API key is valid and active
        if (!$userApiKey->is_valid || !$userApiKey->is_active) {
            $this->logger->warning('Permission denied: API key invalid or inactive', [
                'user_id' => $userId,
                'api_key_id' => $userApiKeyId,
                'is_valid' => $userApiKey->is_valid,
                'is_active' => $userApiKey->is_active
            ]);
            return false;
        }
        
        // Check 3: Model exists and is system-approved
        $model = AIModel::where('id', $modelId)
            ->where('is_active', true)
            ->first();
            
        if (!$model) {
            $this->logger->warning('Permission denied: Model not found or inactive', [
                'model_id' => $modelId
            ]);
            return false;
        }
        
        // Check 4: Model belongs to the same provider as the API key
        if ($model->provider_id !== $userApiKey->provider_id) {
            $this->logger->warning('Permission denied: Model provider mismatch', [
                'api_key_provider_id' => $userApiKey->provider_id,
                'model_provider_id' => $model->provider_id
            ]);
            return false;
        }
        
        // Check 5: User has enabled this model for their API key
        $modelAccess = UserModelAccess::where('user_api_key_id', $userApiKeyId)
            ->where('model_id', $modelId)
            ->where('is_enabled', true)
            ->first();
            
        if (!$modelAccess) {
            $this->logger->warning('Permission denied: Model not enabled for API key', [
                'user_id' => $userId,
                'api_key_id' => $userApiKeyId,
                'model_id' => $modelId
            ]);
            return false;
        }
        
        // Check 6: Model doesn't require special access (or user has it)
        if ($model->requires_special_access && !$this->hasSpecialAccess($userId, $modelId)) {
            $this->logger->warning('Permission denied: Model requires special access', [
                'user_id' => $userId,
                'model_id' => $modelId
            ]);
            return false;
        }
        
        return true;
    }
    
    public function getAvailableModels(int $userId, int $userApiKeyId): Collection
    {
        $cacheKey = "available_models:{$userId}:{$userApiKeyId}";
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return collect($cached);
        }
        
        $models = DB::table('ai_models')
            ->join('user_model_access', 'ai_models.id', '=', 'user_model_access.model_id')
            ->join('user_api_keys', 'user_model_access.user_api_key_id', '=', 'user_api_keys.id')
            ->where('user_api_keys.id', $userApiKeyId)
            ->where('user_api_keys.user_id', $userId)
            ->where('user_api_keys.is_valid', true)
            ->where('user_api_keys.is_active', true)
            ->where('ai_models.is_active', true)
            ->where('user_model_access.is_enabled', true)
            ->select([
                'ai_models.id',
                'ai_models.model_name',
                'ai_models.display_name',
                'ai_models.description',
                'ai_models.max_tokens',
                'ai_models.cost_per_input_token',
                'ai_models.cost_per_output_token',
                'user_model_access.last_used_at',
                'user_model_access.usage_count'
            ])
            ->get();
        
        // Cache for 10 minutes
        $this->cache->put($cacheKey, $models->toArray(), now()->addMinutes(10));
        
        return $models;
    }
    
    public function setModelAccess(int $userId, int $userApiKeyId, int $modelId, bool $enabled): bool
    {
        // Verify user owns the API key
        $userApiKey = UserApiKey::where('id', $userApiKeyId)
            ->where('user_id', $userId)
            ->first();
            
        if (!$userApiKey) {
            throw new AuthorizationException('API key not found or not owned by user');
        }
        
        // Verify model exists and is available for the provider
        $model = AIModel::where('id', $modelId)
            ->where('provider_id', $userApiKey->provider_id)
            ->where('is_active', true)
            ->first();
            
        if (!$model) {
            throw new ModelNotFoundException('Model not found or not available');
        }
        
        // Update or create model access record
        $modelAccess = UserModelAccess::updateOrCreate(
            [
                'user_api_key_id' => $userApiKeyId,
                'model_id' => $modelId
            ],
            [
                'is_enabled' => $enabled
            ]
        );
        
        // Clear relevant caches
        $this->clearPermissionCaches($userId, $userApiKeyId, $modelId);
        
        $this->logger->info('Model access updated', [
            'user_id' => $userId,
            'api_key_id' => $userApiKeyId,
            'model_id' => $modelId,
            'enabled' => $enabled
        ]);
        
        return true;
    }
    
    public function getPermissionError(int $userId, int $userApiKeyId, int $modelId): ?string
    {
        if (!$this->canUseModel($userId, $userApiKeyId, $modelId)) {
            return $this->determinePermissionError($userId, $userApiKeyId, $modelId);
        }
        
        return null;
    }
    
    private function hasSpecialAccess(int $userId, int $modelId): bool
    {
        // Implement special access logic (e.g., premium subscription, admin approval)
        // For now, return false - can be extended later
        return false;
    }
    
    private function determinePermissionError(int $userId, int $userApiKeyId, int $modelId): string
    {
        // Check each permission condition and return specific error
        $userApiKey = UserApiKey::where('id', $userApiKeyId)
            ->where('user_id', $userId)
            ->first();
            
        if (!$userApiKey) {
            return 'API key not found or not owned by user';
        }
        
        if (!$userApiKey->is_valid) {
            return 'API key is invalid. Please revalidate your key.';
        }
        
        if (!$userApiKey->is_active) {
            return 'API key is deactivated. Please activate it to use this model.';
        }
        
        $model = AIModel::find($modelId);
        if (!$model || !$model->is_active) {
            return 'Model is not available or has been deactivated.';
        }
        
        if ($model->provider_id !== $userApiKey->provider_id) {
            return 'Model is not available for this API key provider.';
        }
        
        $modelAccess = UserModelAccess::where('user_api_key_id', $userApiKeyId)
            ->where('model_id', $modelId)
            ->first();
            
        if (!$modelAccess) {
            return 'Model is not available for this API key. Please add the key again to discover available models.';
        }
        
        if (!$modelAccess->is_enabled) {
            return 'Model is disabled for this API key. Please enable it to use.';
        }
        
        if ($model->requires_special_access && !$this->hasSpecialAccess($userId, $modelId)) {
            return 'This model requires special access. Please contact support.';
        }
        
        return 'Access denied for unknown reason.';
    }
    
    private function clearPermissionCaches(int $userId, int $userApiKeyId, int $modelId): void
    {
        $patterns = [
            "model_permission:{$userId}:{$userApiKeyId}:{$modelId}",
            "available_models:{$userId}:{$userApiKeyId}",
            "user_models:{$userApiKeyId}"
        ];
        
        foreach ($patterns as $key) {
            $this->cache->forget($key);
        }
    }
}
```

### 4. Permission Middleware

#### 4.1 Model Access Middleware

```php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\AI\Permissions\ModelPermissionService;

class CheckModelAccess
{
    public function __construct(
        private readonly ModelPermissionService $permissionService
    ) {}
    
    public function handle(Request $request, Closure $next)
    {
        $userId = $request->user()->id;
        $userApiKeyId = $request->input('user_api_key_id');
        $modelId = $request->input('model_id');
        
        if (!$userApiKeyId || !$modelId) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'user_api_key_id and model_id are required'
                ]
            ], 422);
        }
        
        if (!$this->permissionService->canUseModel($userId, $userApiKeyId, $modelId)) {
            $errorMessage = $this->permissionService->getPermissionError($userId, $userApiKeyId, $modelId);
            
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'MODEL_ACCESS_DENIED',
                    'message' => $errorMessage
                ]
            ], 403);
        }
        
        return $next($request);
    }
}
```

### 5. Permission Events

#### 5.1 Event Definitions

```php
namespace App\Events\AI;

class ModelAccessGranted
{
    public function __construct(
        public readonly int $userId,
        public readonly int $userApiKeyId,
        public readonly int $modelId
    ) {}
}

class ModelAccessRevoked
{
    public function __construct(
        public readonly int $userId,
        public readonly int $userApiKeyId,
        public readonly int $modelId
    ) {}
}

class ModelUsed
{
    public function __construct(
        public readonly int $userId,
        public readonly int $userApiKeyId,
        public readonly int $modelId,
        public readonly int $tokensUsed,
        public readonly float $cost
    ) {}
}
```

#### 5.2 Event Listeners

```php
namespace App\Listeners\AI;

class LogModelAccessChange
{
    public function handle($event): void
    {
        $eventType = class_basename($event);
        
        logger()->info("Model access changed", [
            'event_type' => $eventType,
            'user_id' => $event->userId,
            'api_key_id' => $event->userApiKeyId,
            'model_id' => $event->modelId,
            'timestamp' => now()
        ]);
    }
}

class UpdateModelUsageStats
{
    public function handle(ModelUsed $event): void
    {
        // Update usage statistics
        UserModelAccess::where('user_api_key_id', $event->userApiKeyId)
            ->where('model_id', $event->modelId)
            ->update([
                'last_used_at' => now(),
                'usage_count' => DB::raw('usage_count + 1')
            ]);
        
        UserApiKey::where('id', $event->userApiKeyId)
            ->update([
                'usage_count' => DB::raw('usage_count + 1')
            ]);
    }
}
```

### 6. Permission Policies

#### 6.1 Model Access Policy

```php
namespace App\Policies;

use App\Models\User;
use App\Models\UserApiKey;
use App\Models\AIModel;

class ModelAccessPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }
    
    public function view(User $user, UserApiKey $apiKey): bool
    {
        return $user->id === $apiKey->user_id;
    }
    
    public function update(User $user, UserApiKey $apiKey): bool
    {
        return $user->id === $apiKey->user_id;
    }
    
    public function delete(User $user, UserApiKey $apiKey): bool
    {
        return $user->id === $apiKey->user_id;
    }
    
    public function manageModels(User $user, UserApiKey $apiKey): bool
    {
        return $user->id === $apiKey->user_id;
    }
}
```

### 7. Rate Limiting Integration

```php
namespace App\Services\AI\Permissions;

class ModelRateLimiter
{
    public function __construct(
        private readonly CacheManager $cache,
        private readonly Logger $logger
    ) {}
    
    public function checkRateLimit(int $userId, int $modelId): bool
    {
        $key = "rate_limit:{$userId}:{$modelId}:" . now()->format('Y-m-d-H');
        $current = $this->cache->increment($key, 1, now()->addHour());
        
        $limit = $this->getModelRateLimit($modelId);
        
        if ($current > $limit) {
            $this->logger->warning('Rate limit exceeded', [
                'user_id' => $userId,
                'model_id' => $modelId,
                'current' => $current,
                'limit' => $limit
            ]);
            
            return false;
        }
        
        return true;
    }
    
    private function getModelRateLimit(int $modelId): int
    {
        // Get rate limit per model from configuration or database
        $model = AIModel::find($modelId);
        
        return match($model?->model_name) {
            'gpt-4o' => 100, // 100 requests per hour
            'gpt-4o-mini' => 200, // 200 requests per hour
            default => 50 // Default limit
        };
    }
}
```

## Security Considerations

1. **Ownership Verification**: Always verify user owns the API key
2. **Caching Security**: Cache permissions for limited time to prevent stale data
3. **Audit Trail**: Log all permission changes and access attempts
4. **Rate Limiting**: Prevent abuse and manage costs
5. **Input Validation**: Validate all inputs before permission checks
6. **Error Handling**: Don't expose sensitive information in error messages

## Performance Optimizations

1. **Eager Loading**: Load related data efficiently to prevent N+1 queries
2. **Strategic Caching**: Cache permission results for appropriate duration
3. **Database Indexing**: Proper indexes on foreign keys and frequently queried fields
4. **Batch Operations**: Process multiple permission checks together when possible
5. **Lazy Loading**: Only check permissions when actually needed

## Extensibility

The permission system is designed to accommodate:
- Additional permission levels (organization, team, etc.)
- Complex permission rules (time-based, usage-based, etc.)
- Integration with external authorization systems
- Custom permission policies per provider
- Advanced rate limiting strategies
