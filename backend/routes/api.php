<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Routes publiques
Route::post('/login', [AuthController::class, 'login']);
Route::post('/reset-password/{userId}', [AuthController::class, 'resetPassword']);

// Routes protégées par authentification
Route::middleware('auth:sanctum')->group(function () {
    // Authentification
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Gestion des utilisateurs
    Route::get('/users/generate-login', [UserController::class, 'generateLoginSuggestions']);
    Route::get('/users/statistics/overview', [UserController::class, 'statistics']);
    Route::apiResource('users', UserController::class);

    // Logs d'activité (Admin seulement)
    Route::middleware('check.admin')->group(function () {
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
        Route::get('/activity-logs/statistics/overview', [ActivityLogController::class, 'statistics']);
        Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show']);
    });
});

// Route de test
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'timestamp' => now()->toDateTimeString(),
    ]);
});