<?php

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
