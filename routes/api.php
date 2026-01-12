<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// API Version 1
Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('/auth/register', [App\Http\Controllers\Api\V1\AuthController::class, 'register']);
    Route::post('/auth/login', [App\Http\Controllers\Api\V1\AuthController::class, 'login']);

    // Protected key management routes (logout is here because it requires auth context but is technically an auth action)
    Route::post('/auth/logout', [App\Http\Controllers\Api\V1\AuthController::class, 'logout'])->middleware('auth:sanctum');

    // Protected routes
    Route::middleware('auth:sanctum')->group(function () {
        // Token refresh
        Route::post('/auth/refresh', [App\Http\Controllers\Api\V1\AuthController::class, 'refresh']);

        // User profile
        Route::get('/user/profile', [App\Http\Controllers\Api\V1\UserController::class, 'profile']);
        Route::put('/user/profile', [App\Http\Controllers\Api\V1\UserController::class, 'updateProfile']);

        // User password
        Route::put('/user/password', [App\Http\Controllers\Api\V1\UserController::class, 'updatePassword']);

        // User account
        Route::delete('/user/account', [App\Http\Controllers\Api\V1\UserController::class, 'deleteAccount']);

        // User tokens
        Route::get('/user/tokens', [App\Http\Controllers\Api\V1\UserController::class, 'tokens']);
        Route::delete('/user/tokens/{tokenId}', [App\Http\Controllers\Api\V1\UserController::class, 'revokeToken']);
        Route::delete('/user/tokens', [App\Http\Controllers\Api\V1\UserController::class, 'revokeAllTokens']);

        // API Key Management
        Route::get('/keys', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'index']);
        Route::post('/keys', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'store']);
        Route::get('/keys/{keyId}', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'show']);
        Route::put('/keys/{keyId}', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'update']);
        Route::post('/keys/{keyId}/validate', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'revalidate']);
        Route::delete('/keys/{keyId}', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'destroy']);
        Route::get('/keys/{keyId}/models', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'models']);
        Route::put('/keys/{keyId}/models/{modelId}', [App\Http\Controllers\Api\V1\ApiKeyController::class, 'updateModelAccess']);

        // Model Management
        Route::get('/models/available', [App\Http\Controllers\Api\V1\ModelController::class, 'available']);
    });
});

// Health check endpoint
Route::get('/health', App\Http\Controllers\Api\HealthController::class);
