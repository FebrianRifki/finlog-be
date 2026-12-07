<?php

namespace App\Http\Controllers;

use App\Models\BudgetAllocation;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TransactionController extends Controller
{
    /**
     * Display a listing of transactions for the authenticated user.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Transaction::with([
                'budgetAllocation.allocationItem.category',
                'budgetAllocation.monthlyBudget',
            ])->where('user_id', auth()->id());

            if ($request->filled('type')) {
                $query->where('type', $request->query('type'));
            }

            if ($request->filled('budget_allocation_id')) {
                $query->where('budget_allocation_id', $request->query('budget_allocation_id'));
            }

            if ($request->filled('start_date')) {
                $query->whereDate('transaction_date', '>=', $request->query('start_date'));
            }

            if ($request->filled('end_date')) {
                $query->whereDate('transaction_date', '<=', $request->query('end_date'));
            }

            if ($request->filled('month')) {
                $query->whereMonth('transaction_date', substr($request->query('month'), 5, 2))
                    ->whereYear('transaction_date', substr($request->query('month'), 0, 4));
            }

            $transactions = $query->orderBy('transaction_date', 'desc')
                ->orderBy('id', 'desc')
                ->get();

            return $this->successResponse('Transactions retrieved successfully', $transactions);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve transactions', 500, $e->getMessage());
        }
    }

    /**
     * Store a newly created transaction in storage.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $userId = auth()->id();

            $validator = Validator::make($request->all(), [
                'name'                 => 'required|string|max:255',
                'type'                 => 'required|in:expense,income',
                'amount'               => 'required|numeric|min:0',
                'transaction_date'     => 'required|date',
                'budget_allocation_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('budget_allocations', 'id')->whereNull('deleted_at'),
                ],
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            // If budget_allocation_id is provided, verify it belongs to the authenticated user
            if ($request->filled('budget_allocation_id')) {
                $allocationBelongsToUser = BudgetAllocation::where('id', $request->budget_allocation_id)
                    ->whereHas('monthlyBudget', function ($query) use ($userId) {
                        $query->where('user_id', $userId);
                    })
                    ->exists();

                if (!$allocationBelongsToUser) {
                    return $this->errorResponse('Validation failed', 422, [
                        'budget_allocation_id' => ['The selected budget allocation does not belong to you.'],
                    ]);
                }
            }

            $transaction = Transaction::create([
                'user_id'              => $userId,
                'budget_allocation_id' => $request->budget_allocation_id,
                'name'                 => $request->name,
                'type'                 => $request->type,
                'amount'               => $request->amount,
                'transaction_date'     => $request->transaction_date,
            ]);

            $transaction->load([
                'budgetAllocation.allocationItem.category',
                'budgetAllocation.monthlyBudget',
            ]);

            return $this->successResponse('Transaction created successfully', $transaction, 201);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create transaction', 500, $e->getMessage());
        }
    }

    /**
     * Display the specified transaction.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $transaction = Transaction::with([
                'budgetAllocation.allocationItem.category',
                'budgetAllocation.monthlyBudget',
            ])->where('user_id', auth()->id())
                ->findOrFail($id);

            return $this->successResponse('Transaction retrieved successfully', $transaction);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Transaction not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to retrieve transaction', 500, $e->getMessage());
        }
    }

    /**
     * Update the specified transaction in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $userId = auth()->id();
            $transaction = Transaction::where('user_id', $userId)->findOrFail($id);

            $validator = Validator::make($request->all(), [
                'name'                 => 'sometimes|required|string|max:255',
                'type'                 => 'sometimes|required|in:expense,income',
                'amount'               => 'sometimes|required|numeric|min:0',
                'transaction_date'     => 'sometimes|required|date',
                'budget_allocation_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('budget_allocations', 'id')->whereNull('deleted_at'),
                ],
            ]);

            if ($validator->fails()) {
                return $this->errorResponse('Validation failed', 422, $validator->errors());
            }

            if ($request->has('budget_allocation_id') && $request->filled('budget_allocation_id')) {
                $allocationBelongsToUser = BudgetAllocation::where('id', $request->budget_allocation_id)
                    ->whereHas('monthlyBudget', function ($query) use ($userId) {
                        $query->where('user_id', $userId);
                    })
                    ->exists();

                if (!$allocationBelongsToUser) {
                    return $this->errorResponse('Validation failed', 422, [
                        'budget_allocation_id' => ['The selected budget allocation does not belong to you.'],
                    ]);
                }
            }

            $transaction->update($request->only([
                'name',
                'type',
                'amount',
                'transaction_date',
                'budget_allocation_id',
            ]));

            $transaction->load([
                'budgetAllocation.allocationItem.category',
                'budgetAllocation.monthlyBudget',
            ]);

            return $this->successResponse('Transaction updated successfully', $transaction);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Transaction not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to update transaction', 500, $e->getMessage());
        }
    }

    /**
     * Remove the specified transaction from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $transaction = Transaction::where('user_id', auth()->id())->findOrFail($id);
            $transaction->delete();

            return $this->successResponse('Transaction deleted successfully', null);
        } catch (ModelNotFoundException $e) {
            return $this->errorResponse('Transaction not found', 404);
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to delete transaction', 500, $e->getMessage());
        }
    }
}
