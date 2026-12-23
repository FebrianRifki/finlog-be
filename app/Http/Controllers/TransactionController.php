<?php

namespace App\Http\Controllers;

use App\Models\MonthlyBudget;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                'items',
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
            $transaction = new Transaction();
            $transaction->user_id = auth()->id();

            return DB::transaction(fn (): JsonResponse => $this->saveTransaction($request, $transaction));
        } catch (\Throwable $e) {
            return $this->errorResponse('Failed to create transaction', 500, $e->getMessage());
        }
    }

    private function saveTransaction(Request $request, Transaction $transaction): JsonResponse
    {
        $creating = ! $transaction->exists;
        $required = $creating ? 'required' : 'sometimes|required';
        $type = $request->input('type', $transaction->type);
        $validator = Validator::make($request->all(), [
            'name' => "$required|string|max:255",
            'description' => 'nullable|string|max:5000',
            'type' => "$required|in:expense,income",
            'amount' => $creating ? 'required_without:items|numeric|min:0' : 'sometimes|required|numeric|min:0',
            'transaction_date' => "$required|date",
            'budget_allocation_id' => [
                'nullable',
                'integer',
                Rule::exists('budget_allocations', 'id')->whereNull('deleted_at')->whereNull('converted_at')
                    ->where(fn (Builder $query): Builder => $query->whereIn(
                        'monthly_budget_id', MonthlyBudget::select('id')->where('user_id', auth()->id())
                    )),
            ],
            'items' => ['nullable', 'array', 'list', Rule::prohibitedIf($type !== 'expense')],
            'items.*' => 'array:name,quantity,unit_price',
            'items.*.name' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|min:1|max:4294967295',
            'items.*.unit_price' => 'required|integer|min:0',
        ]);

        if ($validator->fails()) {
            return $this->errorResponse('Validation failed', 422, $validator->errors());
        }

        $data = $validator->validated();
        $replaceItems = array_key_exists('items', $data) || $type === 'income';
        $items = $data['items'] ?? [];
        unset($data['items']);

        if ($items !== []) {
            $total = 0;
            foreach ($items as $item) {
                $total += $item['quantity'] * $item['unit_price'];
            }
            if (! is_int($total)) {
                return $this->errorResponse('Validation failed', 422, ['items' => ['Total terlalu besar.']]);
            }
            $data['amount'] = $total;
        } elseif (! $replaceItems && ! $creating && isset($data['amount'])
            && $data['amount'] != $transaction->amount && $transaction->items()->exists()) {
            return $this->errorResponse('Validation failed', 422, ['amount' => ['Ubah rincian untuk mengubah jumlah.']]);
        }

        $transaction->fill($data)->save();
        if ($replaceItems) {
            if (! $creating) {
                $transaction->items()->delete();
            }
            $transaction->items()->createMany($items);
        }

        $transaction->load(['budgetAllocation.allocationItem.category', 'budgetAllocation.monthlyBudget', 'items']);

        return $creating
            ? $this->successResponse('Transaction created successfully', $transaction, 201)
            : $this->successResponse('Transaction updated successfully', $transaction);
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
                'items',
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
            return DB::transaction(function () use ($request, $id): JsonResponse {
                $transaction = Transaction::where('user_id', auth()->id())->lockForUpdate()->findOrFail($id);

                return $this->saveTransaction($request, $transaction);
            });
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
