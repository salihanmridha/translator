# Caching Strategy for Model Availability and Performance

## Overview
This document outlines a comprehensive caching strategy for the translation API system, focusing on model availability, performance optimization, and data consistency. The strategy balances performance gains with data freshness requirements.

## Caching Architecture

### 1. Multi-Level Caching Strategy

```mermaid
graph TD
    A[Application Layer] --> B[L1: In-Memory Cache]
    B --> C[L2: Redis Cache]
    C --> D[L3: Database]
    
    B --> B1[Request Cache]
    B --> B2[Session Cache]
    B --> B3[Configuration Cache]
    
    C --> C1[Model Availability]
    C --> C2[API Key Validation]
    C --> C3[Usage Statistics]
    C --> C4[Provider Status]
    
    D --> D1[Master Data]
    D --> D2[Audit Logs]
    D --> D3[User Data]
```

### 2. Cache Hierarchy and TTL Strategy

| Cache Level | Data Type | TTL | Refresh Strategy | Size Limit |
|-------------|-----------|-----|------------------|-------------|
| L1 (Memory) | Configuration | 1 hour | Startup refresh | 10MB |
| L1 (Memory) | User session | 30 min | On change | 5MB |
| L2 (Redis) | Model availability | 15 min | Background refresh | 100MB |
| L2 (Redis) | API validation | 24 hours | On revalidation | 50MB |
| L2 (Redis) | Usage stats | 15 min | Incremental update | 200MB |
| L2 (Redis) | Provider status | 5 min | Health check | 20MB |

## 1. Model Availability Caching

### 1.1 Model Availability Cache Service

```php
namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use App\Models\UserApiKey;
use App\Models\AIModel;

class ModelAvailabilityCacheService
{
    private const CACHE_TTL = 900; // 15 minutes
    private const BACKGROUND_REFRESH_TTL = 840; // 14 minutes
    
    /**
     * Get available models for user API key
     */
    public function getAvailableModels(int $userApiKeyId): ?array
    {
        $cacheKey = "user_models:{$userApiKeyId}";
        
        // Try to get from cache
        $cached = Cache::get($cacheKey);
        
        if ($cached !== null) {
            // Trigger background refresh if needed
            $this->triggerBackgroundRefreshIfNeeded($cacheKey, $cached);
            return $cached;
        }
        
        // Cache miss - fetch from database
        $models = $this->fetchModelsFromDatabase($userApiKeyId);
        
        // Cache the result
        Cache::put($cacheKey, $models, self::CACHE_TTL);
        
        return $models;
    }
    
    /**
     * Refresh models for specific API key
     */
    public function refreshModels(int $userApiKeyId): void
    {
        $cacheKey = "user_models:{$userApiKeyId}";
        
        // Fetch fresh data
        $models = $this->fetchModelsFromDatabase($userApiKeyId);
        
        // Update cache
        Cache::put($cacheKey, $models, self::CACHE_TTL);
        
        // Update metadata
        Cache::put("{$cacheKey}:updated_at", now(), self::CACHE_TTL);
    }
    
    /**
     * Invalidate models cache for API key
     */
    public function invalidateModels(int $userApiKeyId): void
    {
        $cacheKey = "user_models:{$userApiKeyId}";
        
        Cache::forget($cacheKey);
        Cache::forget("{$cacheKey}:updated_at");
        
        // Also invalidate related caches
        $this->invalidateRelatedCaches($userApiKeyId);
    }
    
    /**
     * Bulk refresh for multiple API keys
     */
    public function bulkRefreshModels(array $userApiKeyIds): void
    {
        foreach ($userApiKeyIds as $keyId) {
            $this->refreshModels($keyId);
        }
    }
    
    /**
     * Pre-warm cache for user
     */
    public function preWarmUserCache(int $userId): void
    {
        $userApiKeys = UserApiKey::where('user_id', $userId)
            ->where('is_active', true)
            ->where('is_valid', true)
            ->pluck('id');
        
        foreach ($userApiKeys as $keyId) {
            $this->refreshModels($keyId);
        }
    }
    
    private function fetchModelsFromDatabase(int $userApiKeyId): array
    {
        return UserApiKey::with([
            'provider',
            'modelAccess.model' => function ($query) {
                $query->where('ai_models.is_active', true);
            }
        ])
        ->where('id', $userApiKeyId)
        ->where('is_active', true)
        ->where('is_valid', true)
        ->first()
        ?->modelAccess
        ->filter(fn($access) => $access->is_enabled)
        ->map(fn($access) => [
            'model_id' => $access->model_id,
            'model_name' => $access->model->model_name,
            'display_name' => $access->model->display_name,
            'provider_id' => $access->model->provider_id,
            'provider_name' => $access->model->provider->name,
            'max_tokens' => $access->model->max_tokens,
            'cost_per_input_token' => $access->model->cost_per_input_token,
            'cost_per_output_token' => $access->model->cost_per_output_token,
            'last_used_at' => $access->last_used_at,
            'usage_count' => $access->usage_count
        ])
        ->values()
        ->toArray() ?? [];
    }
    
    private function triggerBackgroundRefreshIfNeeded(string $cacheKey, array $cached): void
    {
        $updatedAt = Cache::get("{$cacheKey}:updated_at");
        
        if (!$updatedAt || $updatedAt->lt(now()->subMinutes(10))) {
            // Dispatch background job to refresh cache
            dispatch(new RefreshModelAvailabilityJob($cacheKey));
        }
    }
    
    private function invalidateRelatedCaches(int $userApiKeyId): void
    {
        // Invalidate user's available models cache
        $userApiKey = UserApiKey::find($userApiKeyId);
        if ($userApiKey) {
            Cache::forget("available_models:{$userApiKey->user_id}");
        }
        
        // Invalidate permission caches
        $patterns = [
            "model_permission:{$userApiKey->user_id}:{$userApiKeyId}:*",
            "user_model_access:{$userApiKeyId}:*"
        ];
        
        foreach ($patterns as $pattern) {
            Cache::forget($pattern);
        }
    }
}
```

### 1.2 Background Refresh Job

```php
namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use App\Services\Cache\ModelAvailabilityCacheService;

class RefreshModelAvailabilityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;
    
    public int $timeout = 60;
    public int $tries = 3;
    
    public function __construct(
        private readonly string $cacheKey
    ) {}
    
    public function handle(ModelAvailabilityCacheService $cacheService): void
    {
        try {
            // Extract user API key ID from cache key
            $keyId = $this->extractKeyIdFromCacheKey($this->cacheKey);
            
            if ($keyId) {
                $cacheService->refreshModels($keyId);
            }
            
        } catch (\Exception $e) {
            $this->fail($e);
        }
    }
    
    private function extractKeyIdFromCacheKey(string $cacheKey): ?int
    {
        if (preg_match('/user_models:(\d+)/', $cacheKey, $matches)) {
            return (int) $matches[1];
        }
        
        return null;
    }
}
```

## 2. API Key Validation Caching

### 2.1 Validation Cache Service

```php
namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;
use App\Services\AI\Validation\ValidationResult;

class ValidationCacheService
{
    private const CACHE_TTL = 86400; // 24 hours
    
    /**
     * Cache validation result
     */
    public function cacheValidationResult(
        string $provider, 
        string $keyHash, 
        ValidationResult $result
    ): void {
        $cacheKey = "validation:{$provider}:{$keyHash}";
        
        Cache::put($cacheKey, [
            'is_valid' => $result->isValid,
            'error_message' => $result->errorMessage,
            'metadata' => $result->metadata,
            'cached_at' => now()->timestamp
        ], self::CACHE_TTL);
    }
    
    /**
     * Get cached validation result
     */
    public function getCachedValidationResult(string $provider, string $keyHash): ?ValidationResult
    {
        $cacheKey = "validation:{$provider}:{$keyHash}";
        $cached = Cache::get($cacheKey);
        
        if (!$cached) {
            return null;
        }
        
        return new ValidationResult(
            isValid: $cached['is_valid'],
            errorMessage: $cached['error_message'],
            metadata: $cached['metadata']
        );
    }
    
    /**
     * Invalidate validation cache
     */
    public function invalidateValidationCache(string $provider, string $keyHash): void
    {
        $cacheKey = "validation:{$provider}:{$keyHash}";
        Cache::forget($cacheKey);
    }
    
    /**
     * Generate secure hash for API key
     */
    public function generateKeyHash(string $apiKey): string
    {
        // Use HMAC for secure hashing
        return hash_hmac('sha256', $apiKey, config('app.validation_cache_key'));
    }
}
```

## 3. Usage Statistics Caching

### 3.1 Usage Statistics Cache Service

```php
namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class UsageStatsCacheService
{
    private const CACHE_TTL = 900; // 15 minutes
    
    /**
     * Cache user usage statistics
     */
    public function cacheUserStats(int $userId, array $stats, string $period): void
    {
        $cacheKey = "usage_stats:{$userId}:{$period}";
        
        Cache::put($cacheKey, [
            'stats' => $stats,
            'cached_at' => now()->timestamp,
            'period' => $period
        ], self::CACHE_TTL);
        
        // Also cache in Redis for analytics
        $this->updateRedisAnalytics($userId, $stats, $period);
    }
    
    /**
     * Get cached user statistics
     */
    public function getCachedUserStats(int $userId, string $period): ?array
    {
        $cacheKey = "usage_stats:{$userId}:{$period}";
        $cached = Cache::get($cacheKey);
        
        if (!$cached) {
            return null;
        }
        
        return $cached['stats'];
    }
    
    /**
     * Increment usage counters in real-time
     */
    public function incrementUsage(int $userId, int $modelId, array $usage): void
    {
        $redisKey = "realtime_usage:{$userId}:{$modelId}";
        
        // Use Redis atomic operations for real-time updates
        Redis::pipeline(function ($pipe) use ($redisKey, $usage) {
            $pipe->hincrby($redisKey, 'requests', 1);
            $pipe->hincrby($redisKey, 'input_tokens', $usage['input_tokens'] ?? 0);
            $pipe->hincrby($redisKey, 'output_tokens', $usage['output_tokens'] ?? 0);
            $pipe->hincrbyfloat($redisKey, 'cost', $usage['cost'] ?? 0);
            $pipe->expire($redisKey, self::CACHE_TTL);
        });
        
        // Schedule background job to update persistent cache
        dispatch(new UpdateUsageStatsJob($userId, $modelId));
    }
    
    /**
     * Get real-time usage data
     */
    public function getRealTimeUsage(int $userId, int $modelId): array
    {
        $redisKey = "realtime_usage:{$userId}:{$modelId}";
        
        return Redis::hgetall($redisKey) ?: [
            'requests' => 0,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'cost' => 0
        ];
    }
    
    private function updateRedisAnalytics(int $userId, array $stats, string $period): void
    {
        $analyticsKey = "analytics:usage:{$userId}:{$period}";
        
        Redis::hmset($analyticsKey, $stats);
        Redis::expire($analyticsKey, self::CACHE_TTL * 4); // Keep longer for analytics
    }
}
```

## 4. Provider Status Caching

### 4.1 Provider Status Cache Service

```php
namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;
use App\Models\AIProvider;

class ProviderStatusCacheService
{
    private const CACHE_TTL = 300; // 5 minutes
    
    /**
     * Cache provider status
     */
    public function cacheProviderStatus(int $providerId, array $status): void
    {
        $cacheKey = "provider_status:{$providerId}";
        
        Cache::put($cacheKey, [
            'status' => $status,
            'cached_at' => now()->timestamp
        ], self::CACHE_TTL);
    }
    
    /**
     * Get cached provider status
     */
    public function getCachedProviderStatus(int $providerId): ?array
    {
        $cacheKey = "provider_status:{$providerId}";
        $cached = Cache::get($cacheKey);
        
        if (!$cached) {
            return null;
        }
        
        return $cached['status'];
    }
    
    /**
     * Check if provider is healthy
     */
    public function isProviderHealthy(int $providerId): bool
    {
        $status = $this->getCachedProviderStatus($providerId);
        
        return $status && ($status['is_available'] ?? false);
    }
    
    /**
     * Update provider health status
     */
    public function updateProviderHealth(int $providerId, bool $isHealthy, array $metrics = []): void
    {
        $status = [
            'is_available' => $isHealthy,
            'last_check' => now()->toISOString(),
            'response_time_ms' => $metrics['response_time_ms'] ?? null,
            'error_rate' => $metrics['error_rate'] ?? 0,
            'success_rate' => $metrics['success_rate'] ?? 100
        ];
        
        $this->cacheProviderStatus($providerId, $status);
        
        // Trigger alert if provider becomes unhealthy
        if (!$isHealthy) {
            $this->triggerProviderAlert($providerId, $status);
        }
    }
    
    /**
     * Get all healthy providers
     */
    public function getHealthyProviders(): array
    {
        $providerIds = AIProvider::where('is_active', true)->pluck('id');
        $healthyProviders = [];
        
        foreach ($providerIds as $providerId) {
            if ($this->isProviderHealthy($providerId)) {
                $healthyProviders[] = $providerId;
            }
        }
        
        return $healthyProviders;
    }
    
    private function triggerProviderAlert(int $providerId, array $status): void
    {
        // Implementation for provider health alerts
        logger()->warning('Provider health issue detected', [
            'provider_id' => $providerId,
            'status' => $status
        ]);
    }
}
```

## 5. Cache Warming and Preloading

### 5.1 Cache Warming Service

```php
namespace App\Services\Cache;

class CacheWarmingService
{
    public function __construct(
        private readonly ModelAvailabilityCacheService $modelCache,
        private readonly UsageStatsCacheService $usageCache
    ) {}
    
    /**
     * Warm cache for all active users
     */
    public function warmAllUserCaches(): void
    {
        User::where('last_activity_at', '>', now()->subDays(7))
            ->chunk(100, function ($users) {
                foreach ($users as $user) {
                    $this->warmUserCache($user->id);
                }
            });
    }
    
    /**
     * Warm cache for specific user
     */
    public function warmUserCache(int $userId): void
    {
        // Pre-warm model availability
        $this->modelCache->preWarmUserCache($userId);
        
        // Pre-warm usage statistics for common periods
        $periods = ['today', 'week', 'month'];
        foreach ($periods as $period) {
            $this->warmUserUsageStats($userId, $period);
        }
    }
    
    /**
     * Warm system-level caches
     */
    public function warmSystemCaches(): void
    {
        // Warm provider status cache
        $this->warmProviderStatusCache();
        
        // Warm active models cache
        $this->warmActiveModelsCache();
    }
    
    private function warmUserUsageStats(int $userId, string $period): void
    {
        // Trigger usage stats calculation without waiting for cache miss
        dispatch(new WarmUsageStatsJob($userId, $period));
    }
    
    private function warmProviderStatusCache(): void
    {
        dispatch(new WarmProviderStatusJob());
    }
    
    private function warmActiveModelsCache(): void
    {
        dispatch(new WarmActiveModelsJob());
    }
}
```

## 6. Cache Invalidation Strategy

### 6.1 Cache Invalidation Service

```php
namespace App\Services\Cache;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class CacheInvalidationService
{
    /**
     * Invalidate all user-related caches
     */
    public function invalidateUserCaches(int $userId): void
    {
        $patterns = [
            "user_models:{$userId}:*",
            "available_models:{$userId}",
            "usage_stats:{$userId}:*",
            "model_permission:{$userId}:*"
        ];
        
        foreach ($patterns as $pattern) {
            Cache::forget($pattern);
        }
        
        // Also invalidate Redis keys
        $redisPatterns = [
            "realtime_usage:{$userId}:*",
            "analytics:usage:{$userId}:*"
        ];
        
        foreach ($redisPatterns as $pattern) {
            $keys = Redis::keys($pattern);
            if ($keys) {
                Redis::del($keys);
            }
        }
    }
    
    /**
     * Invalidate model-related caches
     */
    public function invalidateModelCaches(int $modelId): void
    {
        $patterns = [
            "model_info:{$modelId}",
            "model_pricing:{$modelId}",
            "model_usage:{$modelId}:*"
        ];
        
        foreach ($patterns as $pattern) {
            Cache::forget($pattern);
        }
    }
    
    /**
     * Invalidate provider-related caches
     */
    public function invalidateProviderCaches(int $providerId): void
    {
        Cache::forget("provider_status:{$providerId}");
        Cache::forget("provider_models:{$providerId}");
        
        // Invalidate all models for this provider
        $modelIds = AIModel::where('provider_id', $providerId)->pluck('id');
        
        foreach ($modelIds as $modelId) {
            $this->invalidateModelCaches($modelId);
        }
    }
    
    /**
     * System-wide cache invalidation
     */
    public function invalidateSystemCaches(): void
    {
        Cache::tags(['system', 'providers', 'models'])->flush();
        
        // Clear Redis analytics
        $keys = Redis::keys('analytics:*');
        if ($keys) {
            Redis::del($keys);
        }
    }
}
```

## 7. Cache Monitoring and Analytics

### 7.1 Cache Monitoring Service

```php
namespace App\Services\Cache;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class CacheMonitoringService
{
    /**
     * Get cache hit rates
     */
    public function getCacheHitRates(): array
    {
        return [
            'model_availability' => $this->getHitRate('user_models:*'),
            'usage_stats' => $this->getHitRate('usage_stats:*'),
            'validation' => $this->getHitRate('validation:*'),
            'provider_status' => $this->getHitRate('provider_status:*')
        ];
    }
    
    /**
     * Get cache memory usage
     */
    public function getCacheMemoryUsage(): array
    {
        $info = Redis::info('memory');
        
        return [
            'used_memory' => $info['used_memory'],
            'max_memory' => $info['maxmemory'],
            'used_memory_human' => $this->formatBytes($info['used_memory']),
            'max_memory_human' => $this->formatBytes($info['maxmemory']),
            'usage_percentage' => $info['maxmemory'] > 0 
                ? ($info['used_memory'] / $info['maxmemory']) * 100 
                : 0
        ];
    }
    
    /**
     * Get cache performance metrics
     */
    public function getCachePerformance(): array
    {
        $stats = Redis::info('stats');
        
        return [
            'total_commands_processed' => $stats['total_commands_processed'],
            'total_connections_received' => $stats['total_connections_received'],
            'keyspace_hits' => $stats['keyspace_hits'],
            'keyspace_misses' => $stats['keyspace_misses'],
            'hit_rate' => $this->calculateHitRate($stats)
        ];
    }
    
    /**
     * Monitor cache health
     */
    public function monitorCacheHealth(): void
    {
        $memoryUsage = $this->getCacheMemoryUsage();
        $hitRates = $this->getCacheHitRates();
        
        // Alert if memory usage is high
        if ($memoryUsage['usage_percentage'] > 80) {
            Log::warning('Cache memory usage high', $memoryUsage);
        }
        
        // Alert if hit rates are low
        foreach ($hitRates as $cacheType => $hitRate) {
            if ($hitRate < 70) {
                Log::warning("Cache hit rate low for {$cacheType}", [
                    'hit_rate' => $hitRate,
                    'cache_type' => $cacheType
                ]);
            }
        }
    }
    
    private function getHitRate(string $pattern): float
    {
        // This would need to be implemented with actual hit/miss tracking
        // For now, return a placeholder
        return 85.0;
    }
    
    private function calculateHitRate(array $stats): float
    {
        $hits = $stats['keyspace_hits'] ?? 0;
        $misses = $stats['keyspace_misses'] ?? 0;
        $total = $hits + $misses;
        
        return $total > 0 ? ($hits / $total) * 100 : 0;
    }
    
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;
        
        while ($bytes >= 1024 && $unitIndex < count($units) - 1) {
            $bytes /= 1024;
            $unitIndex++;
        }
        
        return round($bytes, 2) . ' caching-strategy.md' . $units[$unitIndex];
    }
}
```

## 8. Scheduled Cache Management

### 8.1 Cache Management Commands

```php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Cache\CacheWarmingService;
use App\Services\Cache\CacheInvalidationService;
use App\Services\Cache\CacheMonitoringService;

class CacheManageCommand extends Command
{
    protected $signature = 'cache:manage {action}';
    protected $description = 'Manage application caches';
    
    public function __construct(
        private readonly CacheWarmingService $warmingService,
        private readonly CacheInvalidationService $invalidationService,
        private readonly CacheMonitoringService $monitoringService
    ) {
        parent::__construct();
    }
    
    public function handle(): int
    {
        $action = $this->argument('action');
        
        return match($action) {
            'warm' => $this->warmCaches(),
            'clear' => $this->clearCaches(),
            'monitor' => $this->monitorCaches(),
            'cleanup' => $this->cleanupCaches(),
            default => $this->error("Unknown action: {$action}")
        };
    }
    
    private function warmCaches(): int
    {
        $this->info('Warming system caches...');
        $this->warmingService->warmSystemCaches();
        $this->info('System caches warmed successfully');
        
        return 0;
    }
    
    private function clearCaches(): int
    {
        $this->info('Clearing all caches...');
        $this->invalidationService->invalidateSystemCaches();
        $this->info('All caches cleared');
        
        return 0;
    }
    
    private function monitorCaches(): int
    {
        $this->info('Monitoring cache health...');
        
        $memoryUsage = $this->monitoringService->getCacheMemoryUsage();
        $hitRates = $this->monitoringService->getCacheHitRates();
        
        $this->info('Memory Usage: ' . $memoryUsage['usage_percentage'] . '%');
        $this->info('Hit Rates:', $hitRates);
        
        $this->monitoringService->monitorCacheHealth();
        
        return 0;
    }
    
    private function cleanupCaches(): int
    {
        $this->info('Cleaning up expired cache entries...');
        
        // Implementation for cleanup of expired entries
        $this->info('Cache cleanup completed');
        
        return 0;
    }
}
```

## Performance Optimizations

### 1. Cache Optimization Strategies

- **Hierarchical Caching**: L1 (memory) + L2 (Redis) for optimal performance
- **Smart TTL**: Different TTL based on data change frequency
- **Background Refresh**: Proactive cache updates before expiration
- **Compression**: Compress large cached objects to save memory
- **Sharding**: Distribute cache load across multiple Redis instances

### 2. Cache Key Design

- **Consistent Naming**: Use predictable patterns for easy management
- **Versioning**: Include version in cache keys for graceful updates
- **Namespacing**: Separate cache keys by feature area
- **Expiry Metadata**: Store cache timestamp for TTL management

### 3. Cache Warming Strategy

- **User-based**: Warm caches for active users on login
- **Scheduled**: Pre-warm system caches during off-peak hours
- **Event-driven**: Warm related caches on data changes
- **Predictive**: Warm caches based on usage patterns

This comprehensive caching strategy ensures optimal performance while maintaining data consistency and providing real-time capabilities where needed.
