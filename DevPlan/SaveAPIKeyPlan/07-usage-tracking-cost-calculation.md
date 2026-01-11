# Usage Tracking and Cost Calculation System

## Overview
This document outlines a comprehensive system for tracking translation usage, calculating costs, and providing analytics for both users and administrators. The system is designed to be accurate, efficient, and extensible for future pricing models.

## Usage Tracking Architecture

### 1. Usage Data Flow

```mermaid
graph TD
    A[Translation Request] --> B[Pre-Processing]
    B --> C[Token Counting]
    C --> D[Cost Estimation]
    D --> E[API Call to Provider]
    E --> F[Response Processing]
    F --> G[Actual Token Count]
    G --> H[Cost Calculation]
    H --> I[Usage Recording]
    I --> J[Analytics Update]
```

### 2. Usage Tracking Service

#### 2.1 Usage Tracking Interface

```php
namespace App\Services\AI\Usage;

interface UsageTrackingServiceInterface
{
    /**
     * Track a new translation request
     */
    public function trackTranslationRequest(TranslationRequestData $data): TranslationRequest;
    
    /**
     * Update request with actual usage data
     */
    public function updateRequestUsage(int $requestId, ActualUsageData $usage): void;
    
    /**
     * Get usage statistics for a user
     */
    public function getUserUsageStats(int $userId, UsageQueryParams $params): UsageStats;
    
    /**
     * Get cost breakdown for a period
     */
    public function getCostBreakdown(int $userId, string $period): CostBreakdown;
}
```

#### 2.2 Usage Data Objects

```php
class TranslationRequestData
{
    public function __construct(
        public readonly int $userId,
        public readonly int $userApiKeyId,
        public readonly int $modelId,
        public readonly string $sourceLanguage,
        public readonly string $targetLanguage,
        public readonly string $sourceText,
        public readonly int $sourceTextLength
    ) {}
}

class ActualUsageData
{
    public function __construct(
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly float $actualCost,
        public readonly int $responseTimeMs,
        public readonly ?string $errorMessage = null,
        public readonly string $status = 'completed'
    ) {}
}

class UsageStats
{
    public function __construct(
        public readonly int $totalRequests,
        public readonly float $totalCost,
        public readonly int $totalInputTokens,
        public readonly int $totalOutputTokens,
        public readonly float $averageResponseTime,
        public readonly array $byProvider,
        public readonly array $byModel,
        public readonly array $dailyBreakdown
    ) {}
}

class CostBreakdown
{
    public function __construct(
        public readonly float $totalCost,
        public readonly array $byProvider,
        public readonly array $byModel,
        public readonly array $byPeriod,
        public readonly float $averageCostPerRequest
    ) {}
}
```

#### 2.3 Usage Tracking Implementation

```php
namespace App\Services\AI\Usage;

class UsageTrackingService implements UsageTrackingServiceInterface
{
    public function __construct(
        private readonly CostCalculationService $costCalculator,
        private readonly TokenCounterService $tokenCounter,
        private readonly CacheManager $cache,
        private readonly Logger $logger
    ) {}
    
    public function trackTranslationRequest(TranslationRequestData $data): TranslationRequest
    {
        // 1. Get model information
        $model = AIModel::findOrFail($data->modelId);
        
        // 2. Count input tokens
        $inputTokens = $this->tokenCounter->countTokens(
            $data->sourceText,
            $model->model_name
        );
        
        // 3. Estimate cost
        $estimatedCost = $this->costCalculator->estimateCost(
            $model,
            $inputTokens,
            null // Output tokens unknown yet
        );
        
        // 4. Create translation request record
        $request = TranslationRequest::create([
            'user_id' => $data->userId,
            'user_api_key_id' => $data->userApiKeyId,
            'model_id' => $data->modelId,
            'source_language' => $data->sourceLanguage,
            'target_language' => $data->targetLanguage,
            'source_text_length' => $data->sourceTextLength,
            'input_tokens' => $inputTokens,
            'estimated_cost' => $estimatedCost,
            'status' => 'pending'
        ]);
        
        $this->logger->info('Translation request tracked', [
            'request_id' => $request->id,
            'user_id' => $data->userId,
            'model_id' => $data->modelId,
            'input_tokens' => $inputTokens,
            'estimated_cost' => $estimatedCost
        ]);
        
        return $request;
    }
    
    public function updateRequestUsage(int $requestId, ActualUsageData $usage): void
    {
        $request = TranslationRequest::findOrFail($requestId);
        $model = AIModel::findOrFail($request->model_id);
        
        // Calculate actual cost
        $actualCost = $this->costCalculator->calculateCost(
            $model,
            $usage->inputTokens,
            $usage->outputTokens
        );
        
        // Update request with actual usage data
        $request->update([
            'output_tokens' => $usage->outputTokens,
            'actual_cost' => $actualCost,
            'response_time_ms' => $usage->responseTimeMs,
            'status' => $usage->status,
            'error_message' => $usage->errorMessage,
            'completed_at' => now()
        ]);
        
        // Update usage statistics
        $this->updateUsageStatistics($request, $usage);
        
        // Clear relevant caches
        $this->clearUsageCaches($request->user_id);
        
        $this->logger->info('Translation request updated with usage data', [
            'request_id' => $requestId,
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'actual_cost' => $actualCost,
            'status' => $usage->status
        ]);
    }
    
    public function getUserUsageStats(int $userId, UsageQueryParams $params): UsageStats
    {
        $cacheKey = "usage_stats:{$userId}:" . $params->getCacheKey();
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return new UsageStats(...$cached);
        }
        
        // Build query
        $query = TranslationRequest::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$params->startDate, $params->endDate]);
        
        // Get aggregates
        $aggregates = $query->selectRaw('
            COUNT(*) as total_requests,
            SUM(actual_cost) as total_cost,
            SUM(input_tokens) as total_input_tokens,
            SUM(output_tokens) as total_output_tokens,
            AVG(response_time_ms) as average_response_time
        ')->first();
        
        // Get breakdown by provider
        $byProvider = $query->join('ai_models', 'translation_requests.model_id', '=', 'ai_models.id')
            ->join('ai_providers', 'ai_models.provider_id', '=', 'ai_providers.id')
            ->groupBy('ai_providers.id', 'ai_providers.name', 'ai_providers.display_name')
            ->selectRaw('
                ai_providers.id,
                ai_providers.name,
                ai_providers.display_name,
                COUNT(*) as requests,
                SUM(translation_requests.actual_cost) as cost,
                SUM(translation_requests.input_tokens) as input_tokens,
                SUM(translation_requests.output_tokens) as output_tokens
            ')
            ->get()
            ->keyBy('name');
        
        // Get breakdown by model
        $byModel = $query->join('ai_models', 'translation_requests.model_id', '=', 'ai_models.id')
            ->groupBy('ai_models.id', 'ai_models.model_name', 'ai_models.display_name')
            ->selectRaw('
                ai_models.id,
                ai_models.model_name,
                ai_models.display_name,
                COUNT(*) as requests,
                SUM(translation_requests.actual_cost) as cost,
                SUM(translation_requests.input_tokens) as input_tokens,
                SUM(translation_requests.output_tokens) as output_tokens
            ')
            ->get()
            ->keyBy('model_name');
        
        // Get daily breakdown
        $dailyBreakdown = $query->selectRaw('
            DATE(created_at) as date,
            COUNT(*) as requests,
            SUM(actual_cost) as cost,
            SUM(input_tokens) as input_tokens,
            SUM(output_tokens) as output_tokens
        ')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->keyBy('date');
        
        $stats = new UsageStats(
            totalRequests: $aggregates->total_requests ?? 0,
            totalCost: (float) ($aggregates->total_cost ?? 0),
            totalInputTokens: $aggregates->total_input_tokens ?? 0,
            totalOutputTokens: $aggregates->total_output_tokens ?? 0,
            averageResponseTime: (float) ($aggregates->average_response_time ?? 0),
            byProvider: $byProvider->toArray(),
            byModel: $byModel->toArray(),
            dailyBreakdown: $dailyBreakdown->toArray()
        );
        
        // Cache for 15 minutes
        $this->cache->put($cacheKey, $stats->toArray(), now()->addMinutes(15));
        
        return $stats;
    }
    
    public function getCostBreakdown(int $userId, string $period): CostBreakdown
    {
        $dateRange = $this->getDateRangeForPeriod($period);
        
        $query = TranslationRequest::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereBetween('created_at', $dateRange);
        
        // Total cost
        $totalCost = $query->sum('actual_cost');
        $totalRequests = $query->count();
        
        // By provider
        $byProvider = $query->join('ai_models', 'translation_requests.model_id', '=', 'ai_models.id')
            ->join('ai_providers', 'ai_models.provider_id', '=', 'ai_providers.id')
            ->groupBy('ai_providers.name')
            ->selectRaw('
                ai_providers.name,
                ai_providers.display_name,
                SUM(translation_requests.actual_cost) as cost,
                COUNT(*) as requests
            ')
            ->get()
            ->keyBy('name');
        
        // By model
        $byModel = $query->join('ai_models', 'translation_requests.model_id', '=', 'ai_models.id')
            ->groupBy('ai_models.model_name')
            ->selectRaw('
                ai_models.model_name,
                ai_models.display_name,
                SUM(translation_requests.actual_cost) as cost,
                COUNT(*) as requests
            ')
            ->get()
            ->keyBy('model_name');
        
        // By period (daily/weekly/monthly)
        $groupBy = match($period) {
            'week' => 'DATE(created_at)',
            'month' => 'DATE_FORMAT(created_at, "%Y-%m")',
            default => 'DATE(created_at)'
        };
        
        $byPeriod = $query->selectRaw("
            {$groupBy} as period,
            SUM(actual_cost) as cost,
            COUNT(*) as requests
        ")
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->keyBy('period');
        
        return new CostBreakdown(
            totalCost: (float) $totalCost,
            byProvider: $byProvider->toArray(),
            byModel: $byModel->toArray(),
            byPeriod: $byPeriod->toArray(),
            averageCostPerRequest: $totalRequests > 0 ? (float) ($totalCost / $totalRequests) : 0
        );
    }
    
    private function updateUsageStatistics(TranslationRequest $request, ActualUsageData $usage): void
    {
        // Update model access statistics
        UserModelAccess::where('user_api_key_id', $request->user_api_key_id)
            ->where('model_id', $request->model_id)
            ->update([
                'last_used_at' => now(),
                'usage_count' => DB::raw('usage_count + 1')
            ]);
        
        // Update API key statistics
        UserApiKey::where('id', $request->user_api_key_id)
            ->update([
                'usage_count' => DB::raw('usage_count + 1')
            ]);
        
        // Fire usage event for analytics
        event(new ModelUsed(
            userId: $request->user_id,
            userApiKeyId: $request->user_api_key_id,
            modelId: $request->model_id,
            tokensUsed: $usage->inputTokens + $usage->outputTokens,
            cost: $usage->actualCost ?? 0
        ));
    }
    
    private function clearUsageCaches(int $userId): void
    {
        $patterns = [
            "usage_stats:{$userId}:*",
            "cost_breakdown:{$userId}:*",
            "user_usage:{$userId}:*"
        ];
        
        foreach ($patterns as $pattern) {
            $this->cache->forget($pattern);
        }
    }
    
    private function getDateRangeForPeriod(string $period): array
    {
        $now = now();
        
        return match($period) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            'week' => [$now->startOfWeek(), $now->endOfWeek()],
            'month' => [$now->startOfMonth(), $now->endOfMonth()],
            'year' => [$now->startOfYear(), $now->endOfYear()],
            default => [$now->subDays(30), $now]
        };
    }
}
```

## Cost Calculation System

### 1. Cost Calculation Service

```php
namespace App\Services\AI\Usage;

class CostCalculationService
{
    public function __construct(
        private readonly CacheManager $cache,
        private readonly Logger $logger
    ) {}
    
    /**
     * Estimate cost before translation (output tokens unknown)
     */
    public function estimateCost(AIModel $model, int $inputTokens, ?int $outputTokens = null): float
    {
        if ($outputTokens === null) {
            // Estimate output tokens as 50% of input for translation
            $outputTokens = (int) ($inputTokens * 0.5);
        }
        
        return $this->calculateCost($model, $inputTokens, $outputTokens);
    }
    
    /**
     * Calculate actual cost based on token usage
     */
    public function calculateCost(AIModel $model, int $inputTokens, int $outputTokens): float
    {
        $inputCost = ($inputTokens / 1000000) * $model->cost_per_input_token;
        $outputCost = ($outputTokens / 1000000) * $model->cost_per_output_token;
        
        $totalCost = $inputCost + $outputCost;
        
        // Apply any discounts or pricing rules
        $totalCost = $this->applyPricingRules($model, $totalCost, $inputTokens, $outputTokens);
        
        // Round to 8 decimal places for precision
        return round($totalCost, 8);
    }
    
    /**
     * Get pricing information for a model
     */
    public function getModelPricing(AIModel $model): ModelPricing
    {
        $cacheKey = "model_pricing:{$model->id}";
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return new ModelPricing(...$cached);
        }
        
        $pricing = new ModelPricing(
            modelId: $model->id,
            modelName: $model->model_name,
            costPerInputToken: $model->cost_per_input_token,
            costPerOutputToken: $model->cost_per_output_token,
            maxTokens: $model->max_tokens,
            estimatedCostPer1KChars: $this->estimateCostPer1KCharacters($model),
            pricingTiers: $this->getPricingTiers($model)
        );
        
        // Cache for 1 hour
        $this->cache->put($cacheKey, $pricing->toArray(), now()->addHour());
        
        return $pricing;
    }
    
    private function applyPricingRules(AIModel $model, float $baseCost, int $inputTokens, int $outputTokens): float
    {
        $cost = $baseCost;
        
        // Volume discounts (example: 10% off for >1M tokens)
        if (($inputTokens + $outputTokens) > 1000000) {
            $cost *= 0.9;
        }
        
        // Provider-specific rules
        $cost = $this->applyProviderSpecificRules($model, $cost, $inputTokens, $outputTokens);
        
        // User-specific discounts (could be extended)
        $cost = $this->applyUserDiscounts($model, $cost);
        
        return $cost;
    }
    
    private function applyProviderSpecificRules(AIModel $model, float $cost, int $inputTokens, int $outputTokens): float
    {
        // Provider-specific pricing adjustments
        return match($model->provider->name) {
            'openai' => $this->applyOpenAIRules($cost, $inputTokens, $outputTokens),
            'deepseek' => $this->applyDeepSeekRules($cost, $inputTokens, $outputTokens),
            'gemini' => $this->applyGeminiRules($cost, $inputTokens, $outputTokens),
            default => $cost
        };
    }
    
    private function applyOpenAIRules(float $cost, int $inputTokens, int $outputTokens): float
    {
        // OpenAI-specific pricing rules
        // Example: GPT-4o has different pricing for different context lengths
        return $cost;
    }
    
    private function applyUserDiscounts(AIModel $model, float $cost): float
    {
        // This could be extended to include user-specific discounts
        // based on subscription level, usage volume, etc.
        return $cost;
    }
    
    private function estimateCostPer1KCharacters(AIModel $model): float
    {
        // Rough estimation: 1 character ≈ 0.25 tokens (varies by language)
        $tokensPer1KChars = 250;
        
        // Estimate 50% output tokens
        $outputTokens = $tokensPer1KChars * 0.5;
        
        return $this->calculateCost($model, $tokensPer1KChars, $outputTokens);
    }
    
    private function getPricingTiers(AIModel $model): array
    {
        // Define pricing tiers if applicable
        return [
            [
                'min_tokens' => 0,
                'max_tokens' => 100000,
                'input_cost_per_million' => $model->cost_per_input_token,
                'output_cost_per_million' => $model->cost_per_output_token
            ],
            [
                'min_tokens' => 100001,
                'max_tokens' => 1000000,
                'input_cost_per_million' => $model->cost_per_input_token * 0.9,
                'output_cost_per_million' => $model->cost_per_output_token * 0.9
            ]
        ];
    }
}
```

### 2. Token Counting Service

```php
namespace App\Services\AI\Usage;

class TokenCounterService
{
    public function __construct(
        private readonly CacheManager $cache
    ) {}
    
    public function countTokens(string $text, string $model): int
    {
        $cacheKey = "token_count:" . md5($text . $model);
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return $cached;
        }
        
        $tokenCount = $this->calculateTokens($text, $model);
        
        // Cache for 1 hour
        $this->cache->put($cacheKey, $tokenCount, now()->addHour());
        
        return $tokenCount;
    }
    
    private function calculateTokens(string $text, string $model): int
    {
        // Use appropriate tokenizer based on model
        return match(true) {
            str_starts_with($model, 'gpt-') => $this->countGPTTokens($text),
            str_contains($model, 'deepseek') => $this->countDeepSeekTokens($text),
            str_contains($model, 'gemini') => $this->countGeminiTokens($text),
            default => $this->estimateTokens($text) // Fallback estimation
        };
    }
    
    private function countGPTTokens(string $text): int
    {
        // Use tiktoken-php or similar library
        // For now, use rough estimation
        return (int) (strlen($text) / 4);
    }
    
    private function countDeepSeekTokens(string $text): int
    {
        // DeepSeek-specific tokenization
        return (int) (strlen($text) / 3.5);
    }
    
    private function countGeminiTokens(string $text): int
    {
        // Gemini-specific tokenization
        return (int) (strlen($text) / 4);
    }
    
    private function estimateTokens(string $text): int
    {
        // Generic estimation: ~4 characters per token
        return (int) (strlen($text) / 4);
    }
}
```

### 3. Usage Analytics Service

```php
namespace App\Services\AI\Usage;

class UsageAnalyticsService
{
    public function __construct(
        private readonly UsageTrackingService $usageTracker,
        private readonly CacheManager $cache
    ) {}
    
    /**
     * Get comprehensive usage analytics for admin dashboard
     */
    public function getSystemAnalytics(string $period = 'month'): SystemAnalytics
    {
        $cacheKey = "system_analytics:{$period}";
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return new SystemAnalytics(...$cached);
        }
        
        $dateRange = $this->getDateRangeForPeriod($period);
        
        // System-wide statistics
        $systemStats = TranslationRequest::whereBetween('created_at', $dateRange)
            ->where('status', 'completed')
            ->selectRaw('
                COUNT(*) as total_requests,
                SUM(actual_cost) as total_cost,
                SUM(input_tokens) as total_input_tokens,
                SUM(output_tokens) as total_output_tokens,
                AVG(response_time_ms) as average_response_time,
                COUNT(DISTINCT user_id) as active_users
            ')
            ->first();
        
        // Top providers by usage
        $topProviders = TranslationRequest::join('ai_models', 'translation_requests.model_id', '=', 'ai_models.id')
            ->join('ai_providers', 'ai_models.provider_id', '=', 'ai_providers.id')
            ->whereBetween('translation_requests.created_at', $dateRange)
            ->where('translation_requests.status', 'completed')
            ->groupBy('ai_providers.id', 'ai_providers.name', 'ai_providers.display_name')
            ->selectRaw('
                ai_providers.id,
                ai_providers.name,
                ai_providers.display_name,
                COUNT(*) as requests,
                SUM(translation_requests.actual_cost) as cost,
                SUM(translation_requests.input_tokens) as input_tokens,
                SUM(translation_requests.output_tokens) as output_tokens
            ')
            ->orderBy('requests', 'desc')
            ->limit(10)
            ->get();
        
        // Top models by usage
        $topModels = TranslationRequest::join('ai_models', 'translation_requests.model_id', '=', 'ai_models.id')
            ->whereBetween('translation_requests.created_at', $dateRange)
            ->where('translation_requests.status', 'completed')
            ->groupBy('ai_models.id', 'ai_models.model_name', 'ai_models.display_name')
            ->selectRaw('
                ai_models.id,
                ai_models.model_name,
                ai_models.display_name,
                COUNT(*) as requests,
                SUM(translation_requests.actual_cost) as cost,
                AVG(translation_requests.response_time_ms) as avg_response_time
            ')
            ->orderBy('requests', 'desc')
            ->limit(10)
            ->get();
        
        // Daily usage trend
        $dailyTrend = TranslationRequest::whereBetween('created_at', $dateRange)
            ->where('status', 'completed')
            ->selectRaw('
                DATE(created_at) as date,
                COUNT(*) as requests,
                SUM(actual_cost) as cost,
                COUNT(DISTINCT user_id) as active_users
            ')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
        
        $analytics = new SystemAnalytics(
            totalRequests: $systemStats->total_requests ?? 0,
            totalCost: (float) ($systemStats->total_cost ?? 0),
            totalInputTokens: $systemStats->total_input_tokens ?? 0,
            totalOutputTokens: $systemStats->total_output_tokens ?? 0,
            averageResponseTime: (float) ($systemStats->average_response_time ?? 0),
            activeUsers: $systemStats->active_users ?? 0,
            topProviders: $topProviders->toArray(),
            topModels: $topModels->toArray(),
            dailyTrend: $dailyTrend->toArray()
        );
        
        // Cache for 30 minutes
        $this->cache->put($cacheKey, $analytics->toArray(), now()->addMinutes(30));
        
        return $analytics;
    }
    
    /**
     * Get user-specific analytics
     */
    public function getUserAnalytics(int $userId, string $period = 'month'): UserAnalytics
    {
        // Similar implementation for user-specific analytics
        // Including usage patterns, preferred models, cost trends, etc.
    }
    
    private function getDateRangeForPeriod(string $period): array
    {
        $now = now();
        
        return match($period) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            'week' => [$now->startOfWeek(), $now->endOfWeek()],
            'month' => [$now->startOfMonth(), $now->endOfMonth()],
            'year' => [$now->startOfYear(), $now->endOfYear()],
            default => [$now->subDays(30), $now]
        };
    }
}
```

## Performance Optimizations

### 1. Database Indexing
- Composite indexes on (user_id, created_at) for user queries
- Indexes on status, model_id, and provider_id for filtering
- Partitioning for large translation_requests table by date

### 2. Caching Strategy
- Cache user statistics for 15 minutes
- Cache system analytics for 30 minutes
- Cache pricing information for 1 hour
- Cache token counts for repeated text

### 3. Batch Processing
- Process usage updates in batches for high-volume scenarios
- Queue analytics calculations for background processing
- Aggregate daily statistics in scheduled jobs

## Security and Privacy

### 1. Data Protection
- Encrypt sensitive usage data if required
- Implement data retention policies
- Provide user data export capabilities

### 2. Cost Control
- Implement spending limits per user
- Alert on unusual usage patterns
- Provide cost breakdown transparency

### 3. Audit Trail
- Log all usage tracking operations
- Track cost calculation changes
- Monitor for fraud or abuse

## Extensibility

The system is designed to accommodate:
- Additional cost models (per-character, per-request, etc.)
- Complex pricing rules (tiered pricing, discounts, etc.)
- Multiple currency support
- Advanced analytics and reporting features
- Integration with billing systems
- Usage quotas and limits
