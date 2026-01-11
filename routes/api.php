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
    Route::group(['middleware' => ['api']], function () {
        // Authentication routes
        Route::post('/auth/register', [App\Http\Controllers\Api\V1\AuthController::class, 'register']);
        Route::post('/auth/login', [App\Http\Controllers\Api\V1\AuthController::class, 'login']);
        Route::post('/auth/logout', [App\Http\Controllers\Api\V1\AuthController::class, 'logout'])
            ->middleware('auth:sanctum');

        // Add other public routes here
    });

    // Protected routes
    Route::group(['middleware' => ['auth:sanctum', 'api']], function () {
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

        // Add other protected routes here
    });
});

// Health check endpoint
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toISOString(),
        'version' => '1.0.0'
    ]);
});
