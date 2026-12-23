<?php

namespace App\Services;

use App\Models\BudgetAllocation;
use App\Models\MonthlyBudget;
use App\Models\SavingGoal;
use App\Models\SavingTransaction;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class FinancialSummary
{
    public function month(int $userId, string $month): array
    {
        $start = $month.'-01';
        $end = CarbonImmutable::parse($start)->addMonth()->toDateString();
        $budgets = MonthlyBudget::where('user_id', $userId);
        $tx = Transaction::where('user_id', $userId);
        $moves = SavingTransaction::whereIn('saving_goal_id', SavingGoal::where('user_id', $userId)->select('id'));
        $beforeIncome = (int) (clone $budgets)->where('period', '<', $start)->sum('income_amount');
        $current = $budgets->where('period', '>=', $start)->where('period', '<', $end);
        $initial = (int) (clone $current)->sum('income_amount');
        $allocations = BudgetAllocation::whereIn('monthly_budget_id', $current->select('id'));
        $budgeted = (int) (clone $allocations)->whereNull('converted_at')->sum('target_amount');
        $converted = $allocations->whereNotNull('converted_at')->pluck('allocation_item_id')->all();

        $totals = static function (Builder $query, string $positive, string $negative) use ($start, $end): array {
            $rows = $query->where('transaction_date', '<', $end)
                ->selectRaw('type, SUM(CASE WHEN transaction_date < ? THEN amount ELSE 0 END) AS prior,
                             SUM(CASE WHEN transaction_date >= ? THEN amount ELSE 0 END) AS present', [$start, $start])
                ->groupBy('type')->get()->keyBy('type');

            return [(int) ($rows[$positive]->prior ?? 0) - (int) ($rows[$negative]->prior ?? 0), (int) ($rows[$positive]->present ?? 0), (int) ($rows[$negative]->present ?? 0)];
        };
        [$prior,$income,$expense] = $totals($tx, 'income', 'expense');
        [$saved,$deposits,$withdrawals] = $totals($moves, 'deposit', 'withdrawal');
        $opening = $beforeIncome + $prior - $saved;
        $available = $opening + $initial + $income - $expense - $deposits + $withdrawals;
        $savings = $saved + $deposits - $withdrawals;

        return [
            'month' => $month,
            'opening_balance' => $opening,
            'initial_income' => $initial,
            'additional_income' => $income,
            'total_income' => $initial + $income,
            'total_expense' => $expense,
            'total_budgeted' => $budgeted,
            'unbudgeted' => $initial - $budgeted,
            'converted_item_ids' => $converted,
            'saving_deposits' => $deposits,
            'saving_withdrawals' => $withdrawals,
            'available_balance' => $available,
            'total_savings' => $savings,
            'total_assets' => $available + $savings,
        ];
    }
}
