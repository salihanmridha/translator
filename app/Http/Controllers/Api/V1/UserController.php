<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class UserController extends BaseApiController
{
    #[OA\Get(
        path: "/api/v1/user/profile",
        summary: "Get user profile",
        description: "Retrieve the authenticated user's profile information",
        operationId: "getUserProfile",
        tags: ["User Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\Response(
        response: 200,
        description: "Profile retrieved successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Success"),
                new OA\Property(
                    property: "data",
                    type: "object",
                    properties: [
                        new OA\Property(property: "id", type: "integer", example: 1),
                        new OA\Property(property: "name", type: "string", example: "John Doe"),
                        new OA\Property(property: "email", type: "string", example: "john@example.com"),
                        new OA\Property(property: "created_at", type: "string", format: "date-time"),
                        new OA\Property(property: "updated_at", type: "string", format: "date-time")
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
    public function profile(Request $request)
    {
        return ApiResponse::success($request->user());
    }

    #[OA\Put(
        path: "/api/v1/user/profile",
        summary: "Update user profile",
        description: "Update the authenticated user's profile information",
        operationId: "updateUserProfile",
        tags: ["User Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "name", type: "string", example: "Jane Doe", description: "User's full name"),
                new OA\Property(property: "email", type: "string", format: "email", example: "jane@example.com", description: "User's email address")
            ]
        )
    )]
    #[OA\Response(
        response: 200,
        description: "Profile updated successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Profile updated successfully"),
                new OA\Property(
                    property: "data",
                    type: "object",
                    properties: [
                        new OA\Property(property: "id", type: "integer", example: 1),
                        new OA\Property(property: "name", type: "string", example: "Jane Doe"),
                        new OA\Property(property: "email", type: "string", example: "jane@example.com")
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
                new OA\Property(property: "message", type: "string", example: "The given data was invalid.")
            ]
        )
    )]
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
        ]);

        $user->update($validated);

        return ApiResponse::success($user, 'Profile updated successfully');
    }

    #[OA\Put(
        path: "/api/v1/user/password",
        summary: "Update user password",
        description: "Change the authenticated user's password",
        operationId: "updateUserPassword",
        tags: ["User Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ["current_password", "password", "password_confirmation"],
            properties: [
                new OA\Property(property: "current_password", type: "string", format: "password", example: "OldPassword123!", description: "Current password"),
                new OA\Property(property: "password", type: "string", format: "password", example: "NewPassword123!", description: "New password (min 8 chars, must contain uppercase, lowercase, digit, and special character)"),
                new OA\Property(property: "password_confirmation", type: "string", format: "password", example: "NewPassword123!", description: "Password confirmation")
            ]
        )
    )]
    #[OA\Response(
        response: 200,
        description: "Password updated successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Password updated successfully. Please login again."),
                new OA\Property(property: "data", type: "null")
            ]
        )
    )]
    #[OA\Response(
        response: 422,
        description: "Validation error or incorrect current password",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "Current password is incorrect")
            ]
        )
    )]
    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/[a-z]/',
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
                'regex:/[@$!%*#?&]/',
            ],
        ]);

        $user = $request->user();

        // Verify current password
        if (!Hash::check($validated['current_password'], $user->password)) {
            return ApiResponse::error('Current password is incorrect', null, 422);
        }

        // Update password
        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Revoke all tokens
        $user->tokens()->delete();

        return ApiResponse::success(null, 'Password updated successfully. Please login again.');
    }

    #[OA\Delete(
        path: "/api/v1/user/account",
        summary: "Delete user account",
        description: "Permanently delete the authenticated user's account",
        operationId: "deleteUserAccount",
        tags: ["User Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ["password", "confirmation"],
            properties: [
                new OA\Property(property: "password", type: "string", format: "password", example: "Password123!", description: "User's password for confirmation"),
                new OA\Property(property: "confirmation", type: "string", example: "DELETE", description: "Must be exactly 'DELETE' (case-sensitive)")
            ]
        )
    )]
    #[OA\Response(
        response: 204,
        description: "Account deleted successfully"
    )]
    #[OA\Response(
        response: 422,
        description: "Validation error or incorrect password",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "Password is incorrect")
            ]
        )
    )]
    public function deleteAccount(Request $request)
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
            'confirmation' => ['required', 'string', 'in:DELETE'],
        ]);

        $user = $request->user();

        // Verify password
        if (!Hash::check($validated['password'], $user->password)) {
            return ApiResponse::error('Password is incorrect', null, 422);
        }

        // Revoke all tokens
        $user->tokens()->delete();

        // Delete user
        $user->delete();

        return ApiResponse::noContent();
    }

    #[OA\Get(
        path: "/api/v1/user/tokens",
        summary: "Get all user tokens",
        description: "Retrieve all active access tokens for the authenticated user",
        operationId: "getUserTokens",
        tags: ["Token Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\Response(
        response: 200,
        description: "Tokens retrieved successfully",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: true),
                new OA\Property(property: "message", type: "string", example: "Success"),
                new OA\Property(
                    property: "data",
                    type: "array",
                    items: new OA\Items(
                        type: "object",
                        properties: [
                            new OA\Property(property: "id", type: "integer", example: 1),
                            new OA\Property(property: "name", type: "string", example: "API Token"),
                            new OA\Property(property: "created_at", type: "string", format: "date-time"),
                            new OA\Property(property: "last_used_at", type: "string", format: "date-time", nullable: true)
                        ]
                    )
                )
            ]
        )
    )]
    public function tokens(Request $request)
    {
        $tokens = $request->user()->tokens()->get(['id', 'name', 'created_at', 'last_used_at']);

        return ApiResponse::success($tokens);
    }

    #[OA\Delete(
        path: "/api/v1/user/tokens/{tokenId}",
        summary: "Revoke a specific token",
        description: "Revoke a specific access token by its ID",
        operationId: "revokeUserToken",
        tags: ["Token Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\Parameter(
        name: "tokenId",
        in: "path",
        description: "ID of the token to revoke",
        required: true,
        schema: new OA\Schema(type: "integer", example: 1)
    )]
    #[OA\Response(
        response: 204,
        description: "Token revoked successfully"
    )]
    #[OA\Response(
        response: 404,
        description: "Token not found",
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: "success", type: "boolean", example: false),
                new OA\Property(property: "message", type: "string", example: "Token not found")
            ]
        )
    )]
    public function revokeToken(Request $request, $tokenId)
    {
        $user = $request->user();
        $token = $user->tokens()->find($tokenId);

        if (!$token) {
            return ApiResponse::notFound('Token not found');
        }

        $token->delete();

        return ApiResponse::noContent();
    }

    #[OA\Delete(
        path: "/api/v1/user/tokens",
        summary: "Revoke all tokens except current",
        description: "Revoke all access tokens except the currently authenticated one",
        operationId: "revokeAllUserTokens",
        tags: ["Token Management"],
        security: [["sanctum" => []]]
    )]
    #[OA\Response(
        response: 204,
        description: "All other tokens revoked successfully"
    )]
    public function revokeAllTokens(Request $request)
    {
        $user = $request->user();
        $currentTokenId = $user->currentAccessToken()->id;

        // Delete all tokens except current
        $user->tokens()->where('id', '!=', $currentTokenId)->delete();

        return ApiResponse::noContent();
    }
}
