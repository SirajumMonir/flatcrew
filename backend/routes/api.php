<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MessSettingController;
use App\Http\Controllers\Api\MealController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\MessageController;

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

    // Finance, Bazar, Bills & Auto Meal Rate Summary Routes
    Route::get('/deposits', [FinanceController::class, 'getDeposits']);
    Route::post('/deposits', [FinanceController::class, 'storeDeposit']);

    Route::get('/expenses', [FinanceController::class, 'getExpenses']);
    Route::post('/expenses', [FinanceController::class, 'storeExpense']);

    Route::get('/bills', [FinanceController::class, 'getMonthlyBills']);
    Route::put('/bills', [FinanceController::class, 'updateMonthlyBills']);

    Route::get('/finance/summary', [FinanceController::class, 'getMonthlySummary']);

    // Community Chat & Notice Board Routes
    Route::get('/messages', [MessageController::class, 'index']);
    Route::post('/messages', [MessageController::class, 'store']);
});