<?php

use App\Http\Controllers\AllocationItemController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BudgetAllocationController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\MonthlyBudgetController;
use App\Http\Controllers\SavingController;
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

    Route::controller(SavingController::class)->group(function (): void {
        Route::get('financial-summary', 'summary');
        Route::get('saving-transactions', 'activity');
        Route::post('budget-allocations/{id}/convert-to-saving', 'convert')->whereNumber('id');
        Route::get('saving-goals', 'index');
        Route::post('saving-goals', 'store');
        Route::prefix('saving-goals/{id}')->where(['id' => '[0-9]+'])->group(function (): void {
            Route::get('/', 'show');
            Route::patch('/', 'update');
            Route::delete('/', 'destroy');
            Route::post('archive', 'archive');
            Route::post('restore', 'archive');
            Route::get('transactions', 'history');
            Route::post('deposit', 'move');
            Route::post('withdraw', 'move');
            Route::post('transactions/{entry}/reverse', 'move')->whereNumber('entry');
        });
    });

    // Resource Routes
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('allocation-items', AllocationItemController::class);
    Route::apiResource('allocations', AllocationItemController::class);
    Route::apiResource('monthly-budgets', MonthlyBudgetController::class);
    Route::apiResource('budget-allocations', BudgetAllocationController::class);
    Route::apiResource('transactions', TransactionController::class);
});
