<?php

namespace App\Http\Controllers;

use App\Models\AllocationItem;
use App\Models\BudgetAllocation;
use App\Models\MonthlyBudget;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BudgetAllocationController extends Controller
{
    /**
     * Display a listing of budget allocations for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = BudgetAllocation::whereNull('converted_at')->with([
                'monthlyBudget',
                'allocationItem.category',
            ])->whereHas('monthlyBudget', function ($query) {
                $query->where('user_id', auth()->id());
            });

            if ($request->filled('monthly_budget_id')) {
                $query->where('monthly_budget_id', $request->query('monthly_budget_id'));
            }

            if ($request->filled('allocation_item_id')) {
                $query->where('allocation_item_id', $request->query('allocation_item_id'));
            }

            $allocations = $query->get();

            return $this->successResponse('Budget allocations retrieved successfully', $allocations);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve budget allocations', 500, $e->getMessage());
        }
    }

    /**
     * Store a newly created budget allocation in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $userId = auth()->id();

            $validator = Validator::make($request->all(), [
                'monthly_budget_id' => [
                    'required',
                    'integer',
                    Rule::exists('monthly_budgets', 'id')
                        ->where('user_id', $userId)
                        ->whereNull('deleted_at'),
                ],
                'allocation_item_id' => [
                    'required',
                    'integer',
                    Rule::exists('allocation_items', 'id')
                        ->whereNull('deleted_at'),
                ],
                'target_amount' => 'required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            // Ensure the allocation item belongs to a category owned by this user
            $itemBelongsToUser = AllocationItem::where('id', $request->allocation_item_id)
                ->whereHas('category', function ($query) use ($userId) {
                    $query->where('user_id', $userId);
                })
                ->exists();

            if (!$itemBelongsToUser) {
                return $this->errorResponse('Validation failed', 422, [
                    'allocation_item_id' => ['The selected allocation item does not belong to your categories.'],
                ]);
            }

            // Check unique constraint: monthly_budget_id + allocation_item_id
            $alreadyExists = BudgetAllocation::where('monthly_budget_id', $request->monthly_budget_id)
                ->where('allocation_item_id', $request->allocation_item_id)
                ->exists();

            if ($alreadyExists) {
                return $this->errorResponse('Validation failed', 422, [
                    'allocation_item_id' => ['A budget allocation for this item already exists in the selected monthly budget.'],
                ]);
            }

            $budgetAllocation = BudgetAllocation::create([
                'monthly_budget_id'  => $request->monthly_budget_id,
                'allocation_item_id' => $request->allocation_item_id,
                'target_amount'      => $request->target_amount,
            ]);

            $budgetAllocation->load([
                'monthlyBudget',
                'allocationItem.category',
            ]);

            return $this->successResponse('Budget allocation created successfully', $budgetAllocation, 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create budget allocation', 500, $e->getMessage());
        }
    }

    /**
     * Display the specified budget allocation.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $budgetAllocation = BudgetAllocation::whereNull('converted_at')->with([
                'monthlyBudget',
                'allocationItem.category',
                'transactions',
            ])->whereHas('monthlyBudget', function ($query) {
                $query->where('user_id', auth()->id());
            })->findOrFail($id);

            return $this->successResponse('Budget allocation retrieved successfully', $budgetAllocation);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Budget allocation not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve budget allocation', 500, $e->getMessage());
        }
    }

    /**
     * Update the specified budget allocation in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $userId = auth()->id();

            $budgetAllocation = BudgetAllocation::whereNull('converted_at')->whereHas('monthlyBudget', function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'monthly_budget_id' => [
                    'sometimes',
                    'required',
                    'integer',
                    Rule::exists('monthly_budgets', 'id')
                        ->where('user_id', $userId)
                        ->whereNull('deleted_at'),
                ],
                'allocation_item_id' => [
                    'sometimes',
                    'required',
                    'integer',
                    Rule::exists('allocation_items', 'id')
                        ->whereNull('deleted_at'),
                ],
                'target_amount' => 'sometimes|required|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            $targetMonthlyBudgetId = $request->input('monthly_budget_id', $budgetAllocation->monthly_budget_id);
            $targetAllocationItemId = $request->input('allocation_item_id', $budgetAllocation->allocation_item_id);

            if ($request->has('allocation_item_id')) {
                $itemBelongsToUser = AllocationItem::where('id', $targetAllocationItemId)
                    ->whereHas('category', function ($query) use ($userId) {
                        $query->where('user_id', $userId);
                    })
                    ->exists();

                if (!$itemBelongsToUser) {
                    return $this->errorResponse('Validation failed', 422, [
                        'allocation_item_id' => ['The selected allocation item does not belong to your categories.'],
                    ]);
                }
            }

            if ($request->has('monthly_budget_id') || $request->has('allocation_item_id')) {
                $duplicate = BudgetAllocation::where('monthly_budget_id', $targetMonthlyBudgetId)
                    ->where('allocation_item_id', $targetAllocationItemId)
                    ->where('id', '!=', $id)
                    ->exists();

                if ($duplicate) {
                    return $this->errorResponse('Validation failed', 422, [
                        'allocation_item_id' => ['A budget allocation for this item already exists in the selected monthly budget.'],
                    ]);
                }
            }

            $budgetAllocation->update($request->only(['monthly_budget_id', 'allocation_item_id', 'target_amount']));
            $budgetAllocation->load([
                'monthlyBudget',
                'allocationItem.category',
            ]);

            return $this->successResponse('Budget allocation updated successfully', $budgetAllocation);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Budget allocation not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to update budget allocation', 500, $e->getMessage());
        }
    }

    /**
     * Remove the specified budget allocation from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $budgetAllocation = BudgetAllocation::whereNull('converted_at')->whereHas('monthlyBudget', function ($query) {
                $query->where('user_id', auth()->id());
            })->findOrFail($id);

            $budgetAllocation->delete();

            return $this->successResponse('Budget allocation deleted successfully', null);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Budget allocation not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to delete budget allocation', 500, $e->getMessage());
        }
    }
}
