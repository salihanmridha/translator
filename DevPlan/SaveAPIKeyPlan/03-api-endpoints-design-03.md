# API Endpoints Design for AI Model Management

## Overview
This document outlines the RESTful API endpoints for managing AI provider API keys, model access, and translation functionality in the Laravel application.

## Authentication & Authorization
- All endpoints (except public health check) require authentication via Laravel Sanctum
- Admin endpoints require `admin` role in the `users` table
- Users can only access their own API keys and usage data

## API Versioning
All endpoints are versioned under `/api/v1/` for future compatibility.

## 1. API Key Management Endpoints

### 1.1 Add New API Key
```http
POST /api/v1/keys
Authorization: Bearer {token}
Content-Type: application/json

{
  "provider_id": 1,
  "key_name": "My OpenAI Key",
  "api_key": "sk-actual-api-key-here"
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "id": 123,
    "provider": {
      "id": 1,
      "name": "openai",
      "display_name": "OpenAI"
    },
    "key_name": "My OpenAI Key",
    "key_identifier": "sk-****abcd",
    "is_valid": true,
    "is_active": true,
    "available_models": [
      {
        "id": 1,
        "model_name": "gpt-4o",
        "display_name": "GPT-4o",
        "is_enabled": true
      },
      {
        "id": 2,
        "model_name": "gpt-4o-mini",
        "display_name": "GPT-4o Mini",
        "is_enabled": false
      }
    ],
    "created_at": "2026-01-11T13:45:00Z"
  }
}
```

### 1.2 List User API Keys
```http
GET /api/v1/keys
Authorization: Bearer {token}
```

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "id": 123,
      "provider": {
        "name": "openai",
        "display_name": "OpenAI"
      },
      "key_name": "My OpenAI Key",
      "key_identifier": "sk-****abcd",
      "is_valid": true,
      "is_active": true,
      "last_validated_at": "2026-01-11T13:45:00Z",
      "usage_count": 25,
      "enabled_models_count": 2,
      "created_at": "2026-01-11T13:45:00Z"
    }
  ],
  "pagination": {
    "current_page": 1,
    "total_pages": 1,
    "total_items": 1
  }
}
```

### 1.3 Get API Key Details
```http
GET /api/v1/keys/{keyId}
Authorization: Bearer {token}
```

### 1.4 Update API Key
```http
PUT /api/v1/keys/{keyId}
Authorization: Bearer {token}
Content-Type: application/json

{
  "key_name": "Updated Key Name",
  "is_active": false
}
```

### 1.5 Revalidate API Key
```http
POST /api/v1/keys/{keyId}/validate
Authorization: Bearer {token}
```

### 1.6 Delete API Key
```http
DELETE /api/v1/keys/{keyId}
Authorization: Bearer {token}
```

## 2. Model Access Management Endpoints

### 2.1 Enable/Disable Models for API Key
```http
PUT /api/v1/keys/{keyId}/models
Authorization: Bearer {token}
Content-Type: application/json

{
  "models": [
    {
      "model_id": 1,
      "is_enabled": true
    },
    {
      "model_id": 2,
      "is_enabled": false
    }
  ]
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "updated_models": [
      {
        "model_id": 1,
        "model_name": "gpt-4o",
        "is_enabled": true
      },
      {
        "model_id": 2,
        "model_name": "gpt-4o-mini",
        "is_enabled": false
      }
    ]
  }
}
```

### 2.2 Get Available Models for API Key
```http
GET /api/v1/keys/{keyId}/models
Authorization: Bearer {token}
```

### 2.3 Get User's Available Models (All Keys)
```http
GET /api/v1/models/available
Authorization: Bearer {token}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "providers": [
      {
        "provider_id": 1,
        "provider_name": "openai",
        "provider_display_name": "OpenAI",
        "api_keys": [
          {
            "key_id": 123,
            "key_name": "My OpenAI Key",
            "key_identifier": "sk-****abcd",
            "models": [
              {
                "model_id": 1,
                "model_name": "gpt-4o",
                "display_name": "GPT-4o",
                "is_enabled": true,
                "last_used_at": "2026-01-11T12:30:00Z"
              }
            ]
          }
        ]
      }
    ]
  }
}
```

## 3. Translation Endpoints

### 3.1 Get Supported Languages
```http
GET /api/v1/languages
Authorization: Bearer {token}
```

**Response:**
```json
{
  "success": true,
  "data": [
    {
      "code": "en",
      "name": "English",
      "native_name": "English"
    },
    {
      "code": "es",
      "name": "Spanish",
      "native_name": "Español"
    }
  ]
}
```

### 3.2 Translate Text
```http
POST /api/v1/translate
Authorization: Bearer {token}
Content-Type: application/json

{
  "user_api_key_id": 123,
  "model_id": 1,
  "source_language": "en",
  "target_language": "es",
  "text": "Hello, how are you?"
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "request_id": 456,
    "translated_text": "Hola, ¿cómo estás?",
    "source_language": "en",
    "target_language": "es",
    "model_used": {
      "id": 1,
      "name": "gpt-4o",
      "display_name": "GPT-4o"
    },
    "usage": {
      "input_tokens": 8,
      "output_tokens": 7,
      "estimated_cost": 0.000015
    },
    "performance": {
      "response_time_ms": 1250
    },
    "created_at": "2026-01-11T13:45:00Z"
  }
}
```

### 3.3 Get Translation History
```http
GET /api/v1/translations?page=1&limit=20&date_from=2026-01-01&date_to=2026-01-31
Authorization: Bearer {token}
```

### 3.4 Get Translation Details
```http
GET /api/v1/translations/{requestId}
Authorization: Bearer {token}
```

## 4. Usage & Analytics Endpoints

### 4.1 Get Usage Statistics
```http
GET /api/v1/usage/stats?period=month&year=2026&month=1
Authorization: Bearer {token}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "period": {
      "type": "month",
      "year": 2026,
      "month": 1
    },
    "summary": {
      "total_requests": 150,
      "total_cost": 0.125,
      "total_tokens": {
        "input": 2500,
        "output": 1800
      },
      "average_response_time_ms": 1200
    },
    "by_provider": [
      {
        "provider_name": "OpenAI",
        "requests": 100,
        "cost": 0.100,
        "models": [
          {
            "model_name": "gpt-4o",
            "requests": 80,
            "cost": 0.085
          }
        ]
      }
    ]
  }
}
```

### 4.2 Get Usage by API Key
```http
GET /api/v1/usage/keys/{keyId}?period=week
Authorization: Bearer {token}
```

## 5. Admin Endpoints

### 5.1 Manage AI Providers
```http
GET /api/v1/admin/providers
POST /api/v1/admin/providers
PUT /api/v1/admin/providers/{providerId}
DELETE /api/v1/admin/providers/{providerId}
```

### 5.2 Manage AI Models
```http
GET /api/v1/admin/models
POST /api/v1/admin/models
PUT /api/v1/admin/models/{modelId}
DELETE /api/v1/admin/models/{modelId}
```

### 5.3 Get System Usage Analytics
```http
GET /api/v1/admin/analytics/usage
GET /api/v1/admin/analytics/users
GET /api/v1/admin/analytics/models
```

## Error Response Format

All endpoints return consistent error responses:

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The provided API key is invalid",
    "details": {
      "field": "api_key",
      "reason": "Key validation failed with provider"
    }
  }
}
```

## Common Error Codes

- `UNAUTHORIZED`: Invalid or missing authentication token
- `FORBIDDEN`: User doesn't have permission for the resource
- `VALIDATION_ERROR`: Request validation failed
- `NOT_FOUND`: Resource not found
- `RATE_LIMIT_EXCEEDED`: Too many requests
- `API_KEY_INVALID`: Provider API key validation failed
- `MODEL_UNAVAILABLE`: Model not enabled or not available
- `INSUFFICIENT_CREDITS`: User lacks sufficient credits (if implemented)

## Rate Limiting

- Standard users: 100 requests per minute
- Premium users: 500 requests per minute
- Admin endpoints: 1000 requests per minute

## Request/Response Examples

### API Key Validation Flow

1. User submits new API key
2. System validates with provider
3. System fetches available models
4. System compares with admin-approved models
5. Returns key with available models

### Translation Request Flow

1. User selects model and provides text
2. System verifies user has access to the model
3. System checks API key is valid
4. System makes request to provider
5. System logs usage and cost
6. System returns translated text

## Security Considerations

- API keys are encrypted in the database
- Only partial key identifiers are returned in responses
- All sensitive operations require authentication
- Admin endpoints have additional role-based access control
- Input validation and sanitization on all endpoints
- SQL injection protection via Laravel Eloquent
