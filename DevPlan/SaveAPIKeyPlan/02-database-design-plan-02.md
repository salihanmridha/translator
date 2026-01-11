# Database Design for Translation API - AI Model Management

## Overview
This document outlines the database structure for managing AI provider API keys, model access, and usage tracking in a Laravel-based translation application.

## Database Schema Design

### 1. AI Providers Table (`ai_providers`)
Stores information about different AI service providers (OpenAI, DeepSeek, Gemini, etc.)

```sql
CREATE TABLE ai_providers (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL UNIQUE,           -- 'openai', 'deepseek', 'gemini'
    display_name VARCHAR(100) NOT NULL,           -- 'OpenAI', 'DeepSeek', 'Gemini'
    description TEXT NULL,
    api_base_url VARCHAR(255) NOT NULL,           -- Base URL for API calls
    documentation_url VARCHAR(255) NULL,
    is_active BOOLEAN DEFAULT TRUE,               -- Whether provider is enabled
    validation_endpoint VARCHAR(255) NULL,        -- Endpoint for key validation
    models_endpoint VARCHAR(255) NULL,            -- Endpoint to fetch available models
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

### 2. AI Models Table (`ai_models`)
Stores all supported AI models across providers (admin-managed)

```sql
CREATE TABLE ai_models (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    provider_id BIGINT NOT NULL,
    model_name VARCHAR(100) NOT NULL,             -- 'gpt-4o', 'gpt-4o-mini', 'deepseek-chat'
    display_name VARCHAR(100) NOT NULL,           -- 'GPT-4o', 'GPT-4o Mini'
    description TEXT NULL,
    model_type ENUM('text', 'chat') DEFAULT 'text',
    max_tokens INT NULL,                          -- Maximum tokens supported
    cost_per_input_token DECIMAL(10,8) NULL,      -- Cost per 1M input tokens
    cost_per_output_token DECIMAL(10,8) NULL,      -- Cost per 1M output tokens
    is_active BOOLEAN DEFAULT TRUE,               -- Whether model is available
    requires_special_access BOOLEAN DEFAULT FALSE, -- For premium/restricted models
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (provider_id) REFERENCES ai_providers(id) ON DELETE CASCADE,
    UNIQUE KEY unique_provider_model (provider_id, model_name)
);
```

### 3. User API Keys Table (`user_api_keys`)
Stores encrypted API keys for each user

```sql
CREATE TABLE user_api_keys (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    provider_id BIGINT NOT NULL,
    key_name VARCHAR(100) NOT NULL,               -- User-defined name for the key
    encrypted_api_key TEXT NOT NULL,              -- Encrypted API key
    key_identifier VARCHAR(255) NULL,              -- Partial key for display (e.g., sk-****abcd)
    is_valid BOOLEAN DEFAULT FALSE,                -- Validation status
    last_validated_at TIMESTAMP NULL,             -- Last validation timestamp
    validation_error TEXT NULL,                    -- Last validation error message
    is_active BOOLEAN DEFAULT TRUE,               -- Whether user has enabled this key
    usage_count INT DEFAULT 0,                     -- Total usage count
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (provider_id) REFERENCES ai_providers(id) ON DELETE CASCADE,
    INDEX idx_user_provider (user_id, provider_id),
    INDEX idx_user_active (user_id, is_active)
);
```

### 4. User Model Access Table (`user_model_access`)
Defines which models each user can use with their API keys

```sql
CREATE TABLE user_model_access (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_api_key_id BIGINT NOT NULL,
    model_id BIGINT NOT NULL,
    is_enabled BOOLEAN DEFAULT TRUE,              -- Whether user has enabled this model
    last_used_at TIMESTAMP NULL,                   -- Last time this model was used
    usage_count INT DEFAULT 0,                     -- Usage count for this specific model
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_api_key_id) REFERENCES user_api_keys(id) ON DELETE CASCADE,
    FOREIGN KEY (model_id) REFERENCES ai_models(id) ON DELETE CASCADE,
    UNIQUE KEY unique_key_model (user_api_key_id, model_id),
    INDEX idx_key_enabled (user_api_key_id, is_enabled)
);
```


## Key Design Features

### Security
- **API Key Encryption**: All API keys are stored encrypted using Laravel's encryption
- **Key Identifier**: Only partial key information is stored for display purposes
- **Access Control**: Users can only access their own API keys and usage data

### Flexibility
- **Provider Agnostic**: Easy to add new AI providers by adding entries to `ai_providers`
- **Model Management**: Admins can add/remove models without code changes
- **User Choice**: Users can enable/disable specific models per API key

### Validation System
- **Automatic Validation**: System validates API keys when added
- **Model Discovery**: System checks which models are available for each key
- **Error Tracking**: Validation errors are stored for user feedback

### Usage Tracking
- **Detailed Metrics**: Track usage per user, API key, and model
- **Cost Calculation**: Both estimated and actual costs are tracked
- **Performance Monitoring**: Response times and success rates are recorded

## Relationships

```mermaid
erDiagram
    users ||--o{ user_api_keys : has
    ai_providers ||--o{ user_api_keys : uses
    ai_providers ||--o{ ai_models : provides
    user_api_keys ||--o{ user_model_access : grants
    ai_models ||--o{ user_model_access : accessed_by
    user_api_keys ||--o{ translation_requests : uses
    ai_models ||--o{ translation_requests : executed_by
    users ||--o{ translation_requests : makes
```

## Data Flow

1. **Admin Setup**: Admin adds providers and models to the system
2. **User Key Addition**: User adds API key → System validates → Discovers available models
3. **Model Selection**: User enables specific models they want to use
4. **Translation Request**: User selects model → System checks access → Processes request
5. **Usage Tracking**: All requests are logged with cost and performance metrics

## Indexing Strategy

- Primary keys on all tables
- Composite indexes for common query patterns (user_id + provider_id, etc.)
- Indexes on status fields for efficient filtering
- Date indexes for usage reporting

## Future Extensibility

The schema is designed to accommodate:
- New AI providers without schema changes
- Additional model types (image, audio, etc.)
- Complex pricing models
- Rate limiting and quotas
- Multi-tenant scenarios
