<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\MealController;
use App\Http\Controllers\Api\MessageController;
use Illuminate\Support\Facades\Route;

// Health Check Route for Zero-Cost Cloud Hosting (Render / Uptime Monitors)
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'flatcrew-api',
        'timestamp' => now()->toIso8601String(),
    ], 200);
});

// Public Authentication & Flat Onboarding Routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Protected Tenant-Scoped Routes (Requires Bearer Token + Active Flat Membership)
Route::middleware(['auth:sanctum', 'flat'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/members', [AuthController::class, 'members']);

    // Meal Roster & Request Queue Routes
    Route::get('/meals', [MealController::class, 'index']);
    Route::post('/meals/toggle', [MealController::class, 'toggle']);
    Route::get('/meal-requests', [MealController::class, 'requests']);

    // Finance Read Routes
    Route::get('/deposits', [FinanceController::class, 'getDeposits']);
    Route::get('/expenses', [FinanceController::class, 'getExpenses']);
    Route::get('/bills', [FinanceController::class, 'getMonthlyBills']);
    Route::get('/finance/summary', [FinanceController::class, 'getMonthlySummary']);

    // Community Chat & Notice Board Routes (Scoped to flat_id)
    Route::get('/messages', [MessageController::class, 'index']);
    Route::post('/messages', [MessageController::class, 'store']);
    Route::post('/messages/read', [MessageController::class, 'markRead']);
    Route::patch('/messages/{message}', [MessageController::class, 'update']);
    Route::delete('/messages/{message}', [MessageController::class, 'destroy']);
    Route::patch('/messages/{message}/pin', [MessageController::class, 'togglePin']);
    Route::post('/messages/{message}/reactions', [MessageController::class, 'toggleReaction']);

    // Manager-Only Administrative Routes (Scoped to flat_id)
    Route::middleware('manager')->group(function () {
        Route::post('/meals', [MealController::class, 'storeOrUpdate']);
        Route::patch('/meal-requests/{mealRequest}/approve', [MealController::class, 'approveRequest']);
        Route::patch('/meal-requests/{mealRequest}/reject', [MealController::class, 'rejectRequest']);
        Route::post('/deposits', [FinanceController::class, 'storeDeposit']);
        Route::post('/expenses', [FinanceController::class, 'storeExpense']);
        Route::put('/bills', [FinanceController::class, 'updateMonthlyBills']);
        Route::put('/finance/billing-cycle', [FinanceController::class, 'updateBillingCycle']);
        Route::put('/finance/seat-rents', [FinanceController::class, 'updateSeatRents']);
        Route::put('/manager/transfer', [AuthController::class, 'transferManager']);
        Route::delete('/members/{user}', [AuthController::class, 'removeMember']);
        Route::delete('/lobby', [AuthController::class, 'deleteLobby']);
        Route::get('/join-requests', [AuthController::class, 'joinRequests']);
        Route::patch('/join-requests/{flatJoinRequest}/approve', [AuthController::class, 'approveJoinRequest']);
        Route::patch('/join-requests/{flatJoinRequest}/reject', [AuthController::class, 'rejectJoinRequest']);
    });
});
