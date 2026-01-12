<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: "1.0.0",
    title: "Translator API Documentation",
    description: "Comprehensive API documentation for the Translator application. This API provides authentication, user management, and translation services."
)]
#[OA\Contact(
    email: "support@translator.com",
    name: "API Support"
)]
#[OA\License(
    name: "MIT",
    url: "https://opensource.org/licenses/MIT"
)]
#[OA\Server(
    url: L5_SWAGGER_CONST_HOST,
    description: "API Server"
)]
#[OA\SecurityScheme(
    securityScheme: "sanctum",
    type: "http",
    scheme: "bearer",
    bearerFormat: "JWT",
    description: "Enter your bearer token in the format: Bearer {token}"
)]
#[OA\Tag(
    name: "Authentication",
    description: "API endpoints for user authentication and authorization"
)]
#[OA\Tag(
    name: "User Management",
    description: "API endpoints for managing user profile, password, and account"
)]
#[OA\Tag(
    name: "Token Management",
    description: "API endpoints for managing user access tokens"
)]
#[OA\Tag(
    name: "API Keys",
    description: "API Key management operations"
)]
#[OA\Tag(
    name: "Models",
    description: "Model management operations"
)]
#[OA\Tag(
    name: "Health Check",
    description: "API health monitoring endpoints"
)]
class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;
}
