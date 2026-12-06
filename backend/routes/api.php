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
    Route::get('/members', [AuthController::class, 'members']);

    // Read & Member-Accessible Routes
    Route::get('/settings', [MessSettingController::class, 'index']);

    // Meal Management Routes
    Route::get('/meals', [MealController::class, 'index']);
    Route::post('/meals', [MealController::class, 'storeOrUpdate']);
    Route::post('/meals/toggle', [MealController::class, 'toggle']);

    // Finance Read Routes
    Route::get('/deposits', [FinanceController::class, 'getDeposits']);
    Route::get('/expenses', [FinanceController::class, 'getExpenses']);
    Route::get('/bills', [FinanceController::class, 'getMonthlyBills']);
    Route::get('/finance/summary', [FinanceController::class, 'getMonthlySummary']);

    // Community Chat & Notice Board Routes (All operators can view & chat)
    Route::get('/messages', [MessageController::class, 'index']);
    Route::post('/messages', [MessageController::class, 'store']);

    // Manager-Only Administrative Routes
    Route::middleware('manager')->group(function () {
        Route::put('/settings', [MessSettingController::class, 'update']);
        Route::post('/deposits', [FinanceController::class, 'storeDeposit']);
        Route::post('/expenses', [FinanceController::class, 'storeExpense']);
        Route::put('/bills', [FinanceController::class, 'updateMonthlyBills']);
        Route::patch('/messages/{message}/pin', [MessageController::class, 'togglePin']);
        Route::put('/manager/transfer', [AuthController::class, 'transferManager']);
    });
});