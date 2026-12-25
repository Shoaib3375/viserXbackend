<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProductController;
use App\Http\Middleware\RejectCrossSiteRequests;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Every route in this file is served under the /api prefix and always
| answers with JSON (see App\Http\Middleware\ForceJsonResponse).
|
*/

// These endpoints set or read the HttpOnly refresh-token cookie, so they refuse
// requests started by other websites (CSRF, including login CSRF).
Route::middleware(RejectCrossSiteRequests::class)->group(function () {
    // Rate-limited against brute-force attempts.
    Route::middleware('throttle:auth')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
    });

    Route::post('refresh', [AuthController::class, 'refresh'])->middleware('throttle:refresh');
    Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:api');
});

// Everything below requires a valid JWT: "Authorization: Bearer <token>".
Route::middleware('auth:api')->group(function () {
    Route::get('me', [AuthController::class, 'me']);

    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('products', ProductController::class);
});
