# Simple Action Plan - API Key Management

## Overview
This document provides a focused action plan for implementing API key management functionality for your translation application.

## Your Immediate Goal
Save and update AI model API keys with validation and model identification.

## What You Need to Do First

### Step 1: Create 4 Database Tables
Create these 4 tables in your MariaDB database:

```sql
-- 1. AI Providers (OpenAI, DeepSeek, etc.)
CREATE TABLE ai_providers (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,           -- 'openai', 'deepseek'
    display_name VARCHAR(100) NOT NULL,           -- 'OpenAI', 'DeepSeek'
    api_base_url VARCHAR(255) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- 2. AI Models (Admin adds models like gpt-4o, gpt-4o-mini)
CREATE TABLE ai_models (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT NOT NULL,
    model_name VARCHAR(100) NOT NULL,             -- 'gpt-4o', 'gpt-4o-mini'
    display_name VARCHAR(100) NOT NULL,           -- 'GPT-4o', 'GPT-4o Mini'
    cost_per_input_token DECIMAL(10,8),
    cost_per_output_token DECIMAL(10,8),
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (provider_id) REFERENCES ai_providers(id)
);

-- 3. User API Keys (Users store their encrypted keys)
CREATE TABLE user_api_keys (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT NOT NULL,
    provider_id BIGINT NOT NULL,
    key_name VARCHAR(100) NOT NULL,
    encrypted_api_key TEXT NOT NULL,
    key_identifier VARCHAR(255),                  -- For display: sk-****abcd
    is_valid BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (provider_id) REFERENCES ai_providers(id)
);

-- 4. User Model Access (Which models user can use with their key)
CREATE TABLE user_model_access (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_api_key_id BIGINT NOT NULL,
    model_id BIGINT NOT NULL,
    is_enabled BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_api_key_id) REFERENCES user_api_keys(id),
    FOREIGN KEY (model_id) REFERENCES ai_models(id)
);
```

### Step 2: Create API Endpoints
Add these routes to your `routes/api.php`:

```php
// API Key Management
Route::post('/keys', [ApiKeyController::class, 'store']); // Add new key
Route::get('/keys', [ApiKeyController::class, 'index']); // List user's keys
Route::put('/keys/{id}', [ApiKeyController::class, 'update']); // Update key
Route::delete('/keys/{id}', [ApiKeyController::class, 'destroy']); // Delete key

// Model Access
Route::get('/models/available', [ModelController::class, 'available']); // Get user's available models
Route::put('/keys/{id}/models', [ModelController::class, 'updateAccess']); // Enable/disable models

// Translation
Route::post('/translate', [TranslationController::class, 'translate']); // Translate text
```

### Step 3: Basic Validation Logic
Create a simple service to validate API keys:

```php
class ApiKeyValidator {
    public function validateOpenAIKey($key) {
        // Make test call to OpenAI
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $key
        ])->get('https://api.openai.com/v1/models');
        
        return $response->successful();
    }
    
    public function getAvailableModels($key, $provider) {
        // Get models from provider API
        // Return only models that admin has approved in ai_models table
    }
}
```

### Step 4: Simple API Key Flow
1. User submits API key → System validates with provider
2. System gets available models → Matches with admin-approved models
3. User can enable/disable specific models for their key
4. When translating → System checks if model is enabled for that key

## Start Here

1. **First**: Create database migrations for 4 tables above
2. **Second**: Create the API endpoints for adding/listing API keys
3. **Third**: Create validation service for OpenAI (start with one provider)
4. **Fourth**: Test the flow end-to-end

That's it! You can expand later, but this gets your core functionality working.
