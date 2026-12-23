<?php

namespace App\Http\Controllers;

use App\Models\BudgetAllocation;
use App\Models\SavingGoal;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Services\FinancialSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SavingController extends Controller
{
    public function __construct(private FinancialSummary $summary) {}

    private function goal(int $id): SavingGoal
    {
        return SavingGoal::withBalance()->where('user_id', auth()->id())->findOrFail($id);
    }

    private function locked(callable $action): JsonResponse
    {
        return DB::transaction(function () use ($action): JsonResponse {
            User::lockForUpdate()->findOrFail(auth()->id());

            return $action();
        }, 3);
    }

    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m']);

        return $this->successResponse('Ringkasan', DB::transaction(fn (): array => $this->summary->month(auth()->id(), $data['month'])));
    }

    public function index(): JsonResponse
    {
        return $this->successResponse('Tabungan', SavingGoal::withBalance()->where('user_id', auth()->id())->latest('id')->get());
    }

    public function show(int $id): JsonResponse
    {
        return $this->successResponse('Tabungan', $this->goal($id));
    }

    private function fields(Request $request, bool $partial = false): array
    {
        $prefix = $partial ? 'sometimes|' : '';

        return $request->validate(['name' => $prefix.'required|string|max:150', 'target_amount' => $prefix.'required|integer|min:1|max:999999999999999', 'target_date' => 'nullable|date_format:Y-m-d', 'description' => 'nullable|string|max:1000']);
    }

    public function store(Request $request): JsonResponse
    {
        $goal = SavingGoal::create($this->fields($request) + ['user_id' => auth()->id()]);

        return $this->successResponse('Tabungan dibuat', $this->goal($goal->id), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $this->fields($request, true);

        return $this->locked(function () use ($id, $data): JsonResponse {
            $this->goal($id)->update($data);

            return $this->show($id);
        });
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->locked(function () use ($id): JsonResponse {
            $goal = $this->goal($id);
            if ($goal->movements()->exists() || BudgetAllocation::withTrashed()->where('converted_saving_goal_id', $id)->exists()) {
                return $this->errorResponse('Tabungan memiliki riwayat. Gunakan arsip.', 422);
            }
            $goal->delete();

            return $this->successResponse('Tabungan dihapus');
        });
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        return $this->locked(function () use ($request, $id): JsonResponse {
            $goal = $this->goal($id);
            if ($goal->balance > 0) {
                return $this->errorResponse('Tarik saldo sebelum mengarsipkan.', 422);
            }
            $goal->archived_at = $request->is('*/archive') ? now() : null;
            $goal->save();

            return $this->show($id);
        });
    }

    public function history(int $id): JsonResponse
    {
        return $this->successResponse('Riwayat', $this->goal($id)->movements()->orderByDesc('transaction_date')->latest('id')->get());
    }

    public function activity(): JsonResponse
    {
        $rows = SavingTransaction::join('saving_goals', 'saving_goals.id', '=', 'saving_transactions.saving_goal_id')->where('saving_goals.user_id', auth()->id())->select('saving_transactions.*', 'saving_goals.name as goal_name')->orderByDesc('transaction_date')->orderByDesc('saving_transactions.id')->get();

        return $this->successResponse('Aktivitas', $rows);
    }

    public function move(Request $request, int $id, ?int $entry = null): JsonResponse
    {
        $data = $request->validate(['idempotency_key' => 'required|uuid', 'amount' => ($entry ? 'prohibited' : 'required|integer|min:1|max:999999999999999'), 'description' => 'nullable|string|max:1000']);

        return $this->locked(function () use ($request, $id, $entry, $data): JsonResponse {
            $goal = $this->goal($id);
            $type = $request->is('*/deposit') ? 'deposit' : 'withdrawal';
            if ($entry) {
                $original = $goal->movements()->findOrFail($entry);
                $type = $original->type === 'deposit' ? 'withdrawal' : 'deposit';
                $data['amount'] = $original->amount;
            }
            $amount = (int) $data['amount'];
            $existing = $goal->movements()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->type !== $type || $existing->amount !== $amount || $existing->reversal_of !== $entry || $existing->description !== ($data['description'] ?? null)) {
                    return $this->errorResponse('Permintaan berbeda dengan kunci yang sama.', 409);
                }

                return $this->successResponse('Sudah tercatat', $existing);
            }
            if ($goal->archived_at) {
                return $this->errorResponse('Aktifkan kembali tabungan.', 422);
            }
            if ($entry && ($original->reversal_of || $goal->movements()->where('reversal_of', $entry)->exists())) {
                return $this->errorResponse('Transaksi sudah dikoreksi.', 409);
            }
            $today = now();
            $limit = $type === 'withdrawal' ? $goal->balance : $this->summary->month(auth()->id(), $today->format('Y-m'))['available_balance'];
            if ($amount > $limit) {
                throw ValidationException::withMessages(['amount' => ['Saldo tidak cukup.']]);
            }
            $row = $goal->movements()->create($data + ['type' => $type, 'transaction_date' => $today->toDateString(), 'reversal_of' => $entry]);

            return $this->successResponse('Tercatat', $row, 201);
        });
    }

    public function convert(Request $request, int $id): JsonResponse
    {
        $input = $request->validate(['saving_goal_id' => 'nullable|integer|min:1']);

        return $this->locked(function () use ($id, $input, $request): JsonResponse {
            $row = BudgetAllocation::whereHas('monthlyBudget', fn ($q) => $q->where('user_id', auth()->id()))->lockForUpdate()->findOrFail($id);
            if ($row->converted_at) {
                return $this->errorResponse('Anggaran sudah dipindahkan.', 409);
            }
            if (isset($input['saving_goal_id'])) {
                $goal = $this->goal($input['saving_goal_id']);
                if ($goal->archived_at) {
                    return $this->errorResponse('Pilih tabungan aktif.', 422);
                }
            } else {
                $goal = SavingGoal::create($this->fields($request) + ['user_id' => auth()->id()]);
            }
            $row->converted_at = now();
            $row->converted_saving_goal_id = $goal->id;
            $row->save();

            return $this->successResponse('Anggaran dipindahkan',$this->goal($goal->id));
        });
    }
}
