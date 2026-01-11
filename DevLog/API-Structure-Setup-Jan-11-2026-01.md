# Translator API Documentation

## Overview

This is a RESTful API built with Laravel 12, designed following best practices for API development. The API uses Laravel Sanctum for authentication and follows a structured approach for responses and error handling.

## Authentication

The API uses token-based authentication via Laravel Sanctum. To authenticate, include the token in the Authorization header:

```
Authorization: Bearer {your_token}
```

## API Structure

### Base URL
```
http://localhost:8025/api
```

### API Versioning
The API is versioned using URL prefixes. Currently, version 1 is available:

```
/api/v1/
```

## Standard Response Format

All API responses follow a consistent format:

### Success Response
```json
{
    "success": true,
    "message": "Operation completed successfully",
    "data": {
        // Response data here
    },
    "meta": {
        // Pagination metadata (for paginated responses)
        "current_page": 1,
        "last_page": 10,
        "per_page": 15,
        "total": 150,
        "from": 1,
        "to": 15
    }
}
```

### Error Response
```json
{
    "success": false,
    "message": "Error description",
    "errors": {
        // Validation errors or additional error details
    }
}
```

## Endpoints

### Authentication

#### Register
- **URL**: `POST /api/v1/auth/register`
- **Description**: Register a new user
- **Request Body**:
  ```json
  {
      "name": "John Doe",
      "email": "john@example.com",
      "password": "Password123!",
      "password_confirmation": "Password123!"
  }
  ```
- **Response**: Returns user data and authentication token

#### Login
- **URL**: `POST /api/v1/auth/login`
- **Description**: Authenticate user and get token
- **Request Body**:
  ```json
  {
      "email": "john@example.com",
      "password": "Password123!",
      "device_name": "iPhone 13",
      "remember": true
  }
  ```
- **Response**: Returns user data and authentication token

#### Logout
- **URL**: `POST /api/v1/auth/logout`
- **Description**: Logout user (revoke current token)
- **Authentication**: Required
- **Response**: Success message

#### Refresh Token
- **URL**: `POST /api/v1/auth/refresh`
- **Description**: Refresh authentication token
- **Authentication**: Required
- **Response**: New token

### User Profile

#### Get Profile
- **URL**: `GET /api/v1/user/profile`
- **Description**: Get authenticated user's profile
- **Authentication**: Required
- **Response**: User profile data

#### Update Profile
- **URL**: `PUT /api/v1/user/profile`
- **Description**: Update user profile
- **Authentication**: Required
- **Request Body**:
  ```json
  {
      "name": "John Updated",
      "email": "john.updated@example.com"
  }
  ```
- **Response**: Updated user data

#### Update Password
- **URL**: `PUT /api/v1/user/password`
- **Description**: Update user password
- **Authentication**: Required
- **Request Body**:
  ```json
  {
      "current_password": "OldPassword123!",
      "password": "NewPassword456!",
      "password_confirmation": "NewPassword456!"
  }
  ```
- **Response**: Success message

#### Get Tokens
- **URL**: `GET /api/v1/user/tokens`
- **Description**: Get all active tokens for user
- **Authentication**: Required
- **Response**: List of tokens

#### Revoke Token
- **URL**: `DELETE /api/v1/user/tokens/{tokenId}`
- **Description**: Revoke a specific token
- **Authentication**: Required
- **Response**: Success message

#### Revoke All Tokens
- **URL**: `DELETE /api/v1/user/tokens`
- **Description**: Revoke all tokens except current
- **Authentication**: Required
- **Response**: Success message

### Health Check

#### Health Status
- **URL**: `GET /api/health`
- **Description**: Check API health status
- **Authentication**: Not required
- **Response**:
  ```json
  {
      "status": "ok",
      "timestamp": "2023-01-01T12:00:00.000Z",
      "version": "1.0.0"
  }
  ```

## Error Handling

The API returns appropriate HTTP status codes for different scenarios:

- `200` - Success
- `201` - Created
- `202` - Accepted
- `204` - No Content
- `400` - Bad Request
- `401` - Unauthorized
- `403` - Forbidden
- `404` - Not Found
- `405` - Method Not Allowed
- `422` - Validation Error
- `500` - Internal Server Error

## Rate Limiting

API endpoints are rate-limited to prevent abuse. The default limit is 60 requests per minute per IP address.

## Security

- All passwords are hashed using bcrypt
- Tokens are revoked on password change
- Input validation is performed on all endpoints
- CORS is configured for cross-origin requests

## Best Practices

1. Always include the authentication token in requests to protected endpoints
2. Handle validation errors gracefully in your client application
3. Implement proper error handling based on HTTP status codes
4. Use pagination for large datasets
5. Revoke tokens when they're no longer needed
6. Use HTTPS in production to protect sensitive data

## Development Setup

1. Run migrations: `php artisan migrate`
2. Install dependencies: `composer install`
3. Generate application key: `php artisan key:generate`
4. Start development server: `php artisan serve`

## Testing

The API includes comprehensive validation and error handling. Test endpoints with various scenarios:
- Valid and invalid inputs
- Authentication with valid and invalid tokens
- Edge cases and error conditions
