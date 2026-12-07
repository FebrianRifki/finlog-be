<?php

use App\Http\Controllers\AllocationItemController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BudgetAllocationController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\MonthlyBudgetController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Public Authentication Routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Authenticated Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Resource Routes
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('allocation-items', AllocationItemController::class);
    Route::apiResource('allocations', AllocationItemController::class);
    Route::apiResource('monthly-budgets', MonthlyBudgetController::class);
    Route::apiResource('budget-allocations', BudgetAllocationController::class);
    Route::apiResource('transactions', TransactionController::class);
});
