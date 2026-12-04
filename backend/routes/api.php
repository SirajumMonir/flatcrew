<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MessSettingController;
use App\Http\Controllers\Api\MealController;

// Public Authentication Routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Protected Routes (Requires Bearer Token)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Mess Settings Routes
    Route::get('/settings', [MessSettingController::class, 'index']);
    Route::put('/settings', [MessSettingController::class, 'update']);

    // Meal Management Routes
    Route::get('/meals', [MealController::class, 'index']);
    Route::post('/meals', [MealController::class, 'storeOrUpdate']);
});