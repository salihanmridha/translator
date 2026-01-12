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

- 100 requests per minute

## Request/Response Examples

### API Key Validation Flow

1. User submits new API key
2. System validates with provider
3. System fetches available models
4. System compares with admin-approved models
5. Returns key with available models

## Security Considerations

- API keys are encrypted in the database
- Only partial key identifiers are returned in responses
- All sensitive operations require authentication
- Input validation and sanitization on all endpoints
- SQL injection protection via Laravel Eloquent
