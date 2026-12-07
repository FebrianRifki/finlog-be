<?php

namespace App\Http\Controllers;

use App\Models\MonthlyBudget;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MonthlyBudgetController extends Controller
{
    /**
     * Display a listing of monthly budgets for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = MonthlyBudget::with('budgetAllocations.allocationItem.category')
                ->where('user_id', auth()->id());

            if ($request->filled('period')) {
                $period = Carbon::parse($request->query('period'))->startOfMonth()->format('Y-m-d');
                $query->whereDate('period', $period);
            } elseif ($request->filled('year')) {
                $query->whereYear('period', $request->query('year'));
            }

            $budgets = $query->orderBy('period', 'desc')->get();

            return $this->successResponse('Monthly budgets retrieved successfully', $budgets);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve monthly budgets', 500, $e->getMessage());
        }
    }

    /**
     * Store a newly created monthly budget in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'period'        => 'required|date',
                'income_amount' => 'required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $period = Carbon::parse($request->period)->startOfMonth()->format('Y-m-d');
            $userId = auth()->id();

            $existing = MonthlyBudget::where('user_id', $userId)
                ->whereDate('period', $period)
                ->first();

            if ($existing) {
                return $this->errorResponse('Validation failed', 422, [
                    'period' => ['Monthly budget for this period already exists.'],
                ]);
            }

            $monthlyBudget = MonthlyBudget::create([
                'user_id'       => $userId,
                'period'        => $period,
                'income_amount' => $request->income_amount,
            ]);

            $monthlyBudget->load('budgetAllocations.allocationItem.category');

            return $this->successResponse('Monthly budget created successfully', $monthlyBudget, 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create monthly budget', 500, $e->getMessage());
        }
    }

    /**
     * Display the specified monthly budget.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $monthlyBudget = MonthlyBudget::with('budgetAllocations.allocationItem.category')
                ->where('user_id', auth()->id())
                ->findOrFail($id);

            return $this->successResponse('Monthly budget retrieved successfully', $monthlyBudget);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Monthly budget not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve monthly budget', 500, $e->getMessage());
        }
    }

    /**
     * Update the specified monthly budget in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $monthlyBudget = MonthlyBudget::where('user_id', auth()->id())->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'period'        => 'sometimes|required|date',
                'income_amount' => 'sometimes|required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $dataToUpdate = [];

            if ($request->has('period')) {
                $period = Carbon::parse($request->period)->startOfMonth()->format('Y-m-d');
                $duplicate = MonthlyBudget::where('user_id', auth()->id())
                    ->whereDate('period', $period)
                    ->where('id', '!=', $id)
                    ->exists();

                if ($duplicate) {
                    return $this->errorResponse('Validation failed', 422, [
                        'period' => ['Monthly budget for this period already exists.'],
                    ]);
                }
                $dataToUpdate['period'] = $period;
            }

            if ($request->has('income_amount')) {
                $dataToUpdate['income_amount'] = $request->income_amount;
            }

            $monthlyBudget->update($dataToUpdate);
            $monthlyBudget->load('budgetAllocations.allocationItem.category');

            return $this->successResponse('Monthly budget updated successfully', $monthlyBudget);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Monthly budget not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to update monthly budget', 500, $e->getMessage());
        }
    }

    /**
     * Remove the specified monthly budget from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $monthlyBudget = MonthlyBudget::where('user_id', auth()->id())->findOrFail($id);
            $monthlyBudget->delete();

            return $this->successResponse('Monthly budget deleted successfully', null);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Monthly budget not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to delete monthly budget', 500, $e->getMessage());
        }
    }
}
