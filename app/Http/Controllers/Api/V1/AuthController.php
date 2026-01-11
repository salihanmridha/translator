<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

class AuthController extends BaseApiController
{
    #[OA\Post(
        path: "/api/v1/auth/register",
        summary: "Register a new user",
        description: "Create a new user account and receive an authentication token",
        operationId: "register",
        tags: ["Authentication"]
    )]
    #[OA\RequestBody(
        required: true,
        description: "User registration data",
        content: new OA\JsonContent(
            required: ["name", "email", "password", "password_confirmation"],
            properties: [
                new OA\Property(property: "name", type: "string", example: "John Doe", description: "Full name of the user"),
                new OA\Property(property: "email", type: "string", format: "email", example: "john@example.com", description: "Email address"),
                new OA\Property(property: "password", type: "string", format: "password", example: "Password123!", description: "Password (min 8 chars, must contain uppercase, lowercase, digit, and special character)"),
                new OA\Property(property: "password_confirmation", type: "string", format: "password", example: "Password123!", description: "Password confirmation")
            ]
        )
    )]
    #[OA\Response(
        response: 201,
        description: "User registered successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "User registered successfully"),
                new OA\Property(
                    property: "data",
                    type: "object",
                    properties: [
                        new OA\Property(
                            property: "user",
                            type: "object",
                            properties: [
                                new OA\Property(property: "id", type: "integer", example: 1),
                                new OA\Property(property: "name", type: "string", example: "John Doe"),
                                new OA\Property(property: "email", type: "string", example: "john@example.com"),
                                new OA\Property(property: "created_at", type: "string", format: "date-time", example: "2024-01-01T12:00:00.000000Z"),
                                new OA\Property(property: "updated_at", type: "string", format: "date-time", example: "2024-01-01T12:00:00.000000Z")
                            ]
                        ),
                        new OA\Property(property: "token", type: "string", example: "1|abcdefghijklmnopqrstuvwxyz1234567890")
                    ]
                )
            ]
        )
    )]
    #[OA\Response(
        response: 422,
        description: "Validation error",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "The given data was invalid."),
                new OA\Property(
                    property: "errors",
                    type: "object",
                    properties: [
                        new OA\Property(property: "email", type: "array", items: new OA\Items(type: "string", example: "The email has already been taken."))
                    ]
                )
            ]
        )
    )]
    public function register(RegisterRequest $request)
    {
        $validated = $request->getValidatedWith();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        $token = $user->createToken('API Token')->plainTextToken;

        return ApiResponse::created([
            'user' => $user,
            'token' => $token,
        ], 'User registered successfully');
    }

    #[OA\Post(
        path: "/api/v1/auth/login",
        summary: "Login user",
        description: "Authenticate user and receive an access token",
        operationId: "login",
        tags: ["Authentication"]
    )]
    #[OA\RequestBody(
        required: true,
        description: "User credentials",
        content: new OA\JsonContent(
            required: ["email", "password"],
            properties: [
                new OA\Property(property: "email", type: "string", format: "email", example: "john@example.com"),
                new OA\Property(property: "password", type: "string", format: "password", example: "Password123!"),
                new OA\Property(property: "remember", type: "boolean", example: false, description: "Keep existing tokens if true")
            ]
        )
    )]
    #[OA\Response(
        response: 200,
        description: "Login successful",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Login successful"),
                new OA\Property(
                    property: "data",
                    type: "object",
                    properties: [
                        new OA\Property(
                            property: "user",
                            type: "object",
                            properties: [
                                new OA\Property(property: "id", type: "integer", example: 1),
                                new OA\Property(property: "name", type: "string", example: "John Doe"),
                                new OA\Property(property: "email", type: "string", example: "john@example.com")
                            ]
                        ),
                        new OA\Property(property: "token", type: "string", example: "1|abcdefghijklmnopqrstuvwxyz1234567890")
                    ]
                )
            ]
        )
    )]
    #[OA\Response(
        response: 401,
        description: "Invalid credentials",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "Invalid credentials")
            ]
        )
    )]
    #[OA\Response(
        response: 422,
        description: "Validation error",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "The given data was invalid.")
            ]
        )
    )]
    public function login(LoginRequest $request)
    {
        $validated = $request->getValidatedWith();

        $credentials = [
            'email' => $validated['email'],
            'password' => $validated['password'],
        ];

        if (!Auth::attempt($credentials)) {
            return ApiResponse::unauthorized('Invalid credentials');
        }

        $user = Auth::user();

        // Revoke old tokens if remember is false
        if (!$validated['remember']) {
            $user->tokens()->delete();
        }

        $token = $user->createToken('API Token')->plainTextToken;

        return ApiResponse::success([
            'user' => $user,
            'token' => $token,
        ], 'Login successful');
    }

    #[OA\Post(
        path: "/api/v1/auth/logout",
        summary: "Logout user",
        description: "Revoke the current access token",
        operationId: "logout",
        tags: ["Authentication"],
        security: [["sanctum" => []]]
    )]
    #[OA\Response(
        response: 200,
        description: "Logged out successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Logged out successfully"),
                new OA\Property(property: "data", type: "null")
            ]
        )
    )]
    #[OA\Response(
        response: 401,
        description: "Unauthenticated",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "Unauthenticated. Please login to continue.")
            ]
        )
    )]
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Logged out successfully');
    }

    // This method seems unused in routes/api.php based on analysis, but keeping it for now
    public function me(Request $request)
    {
        return ApiResponse::success($request->user());
    }

    #[OA\Post(
        path: "/api/v1/auth/refresh",
        summary: "Refresh access token",
        description: "Revoke current token and generate a new one",
        operationId: "refreshToken",
        tags: ["Authentication"],
        security: [["sanctum" => []]]
    )]
    #[OA\Response(
        response: 200,
        description: "Token refreshed successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Token refreshed successfully"),
                new OA\Property(
                    property: "data",
                    type: "object",
                    properties: [
                        new OA\Property(
                            property: "user",
                            type: "object",
                            properties: [
                                new OA\Property(property: "id", type: "integer", example: 1),
                                new OA\Property(property: "name", type: "string", example: "John Doe"),
                                new OA\Property(property: "email", type: "string", example: "john@example.com")
                            ]
                        ),
                        new OA\Property(property: "token", type: "string", example: "2|newabcdefghijklmnopqrstuvwxyz1234567890")
                    ]
                )
            ]
        )
    )]
    #[OA\Response(
        response: 401,
        description: "Unauthenticated",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "Unauthenticated. Please login to continue.")
            ]
        )
    )]
    public function refresh(Request $request)
    {
        $user = $request->user();

        // Revoke current token
        $request->user()->currentAccessToken()->delete();

        // Create new token
        $token = $user->createToken('API Token')->plainTextToken;

        return ApiResponse::success([
            'user' => $user,
            'token' => $token,
        ], 'Token refreshed successfully');
    }
}
