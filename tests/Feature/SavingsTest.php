<?php

namespace Tests\Feature;

use App\Models\AllocationItem;
use App\Models\BudgetAllocation;
use App\Models\Category;
use App\Models\MonthlyBudget;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SavingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_transfers_carry_over_and_corrections_are_auditable(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 22));
        $user = User::factory()->create();
        $this->actingAs($user);
        MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-12-01', 'income_amount' => 4000000]);
        $id = $this->postJson('/api/saving-goals', ['name' => 'Nikah', 'target_amount' => 20000000])->assertCreated()->json('data.id');
        $url = "/api/saving-goals/$id";
        $data = ['amount' => 700000, 'idempotency_key' => Str::uuid()->toString()];
        $this->postJson("$url/deposit", $data)->assertCreated();
        $this->postJson("$url/deposit", $data)->assertOk();
        $this->patchJson($url, ['target_amount' => 500000])->assertOk()->assertJsonPath('data.balance', 700000)->assertJsonPath('data.completed', true);
        $this->postJson("$url/deposit", ['amount' => 4000000, 'idempotency_key' => Str::uuid()])->assertStatus(422);
        $this->postJson("$url/withdraw", ['amount' => 700001, 'idempotency_key' => Str::uuid()])->assertStatus(422);
        $this->postJson("$url/archive")->assertStatus(422);
        $this->travelTo(now()->addMonth());
        $entry = $this->postJson("$url/withdraw", ['amount' => 200000, 'idempotency_key' => Str::uuid()])->assertCreated()->json('data.id');
        $this->getJson('/api/financial-summary?month=2027-01')->assertJsonPath('data.opening_balance', 3300000)->assertJsonPath('data.total_assets', 4000000)->assertJsonPath('data.available_balance', 3500000)->assertJsonPath('data.total_savings', 500000);
        $this->postJson("$url/transactions/$entry/reverse", ['idempotency_key' => Str::uuid()])->assertCreated();
        $this->postJson("$url/transactions/$entry/reverse", ['idempotency_key' => Str::uuid()])->assertStatus(409);
        $this->getJson("$url/transactions")->assertJsonCount(3, 'data');
        $this->deleteJson($url)->assertStatus(422);
        $this->actingAs(User::factory()->create());
        $this->getJson($url)->assertNotFound();
        $this->getJson('/api/saving-transactions')->assertJsonCount(0, 'data');
    }

    public function test_conversion_preserves_history_and_never_moves_cash(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u);
        $b = MonthlyBudget::create(['user_id' => $u->id, 'period' => '2026-12-01', 'income_amount' => 4000000]);
        $c = Category::create(['user_id' => $u->id, 'name' => 'Saving']);
        $i = AllocationItem::create(['category_id' => $c->id, 'name' => 'Nikah']);
        $a = BudgetAllocation::create(['monthly_budget_id' => $b->id, 'allocation_item_id' => $i->id, 'target_amount' => 20000000]);
        $t = Transaction::create(['user_id' => $u->id, 'budget_allocation_id' => $a->id, 'name' => 'Transport', 'transaction_date' => '2026-12-03', 'type' => 'expense', 'amount' => 506740]);
        $url = "/api/budget-allocations/{$a->id}/convert-to-saving";
        $data = ['name' => 'Nikah', 'target_amount' => 20000000];
        $this->postJson($url, $data)->assertOk()->assertJsonPath('data.balance', 0);
        $this->postJson($url, $data)->assertStatus(409);
        $this->getJson('/api/budget-allocations')->assertJsonCount(0, 'data');
        $this->getJson('/api/monthly-budgets')->assertJsonCount(0, 'data.0.budget_allocations');
        $this->getJson('/api/financial-summary?month=2026-12')->assertJsonPath('data.available_balance', 3493260)->assertJsonPath('data.total_budgeted', 0)->assertJsonPath('data.converted_item_ids', [$i->id]);
        $this->assertSame($a->id, $t->fresh()->budgetAllocation->id);
        $this->assertSame(20000000, $a->fresh()->target_amount);
        $this->assertDatabaseCount('saving_goals', 1);
    }

    public function test_existing_goal_link_and_archive_keep_the_original_target(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $budget = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-12-01', 'income_amount' => 1000000]);
        $category = Category::create(['user_id' => $user->id, 'name' => 'Hiburan']);
        $item = AllocationItem::create(['category_id' => $category->id, 'name' => 'Sepatu']);
        $row = BudgetAllocation::create(['monthly_budget_id' => $budget->id, 'allocation_item_id' => $item->id, 'target_amount' => 700000]);
        $id = $this->postJson('/api/saving-goals', ['name' => 'Sepatu', 'target_amount' => 850000])->assertCreated()->json('data.id');
        $this->postJson("/api/budget-allocations/{$row->id}/convert-to-saving", ['saving_goal_id' => $id])->assertOk()->assertJsonPath('data.target_amount', 850000);
        $this->assertDatabaseCount('saving_goals', 1);
        $this->postJson("/api/saving-goals/$id/archive")->assertOk();
        $this->postJson("/api/saving-goals/$id/deposit", ['amount' => 50, 'idempotency_key' => Str::uuid()])->assertStatus(422);
        $this->postJson("/api/saving-goals/$id/restore")->assertOk()->assertJsonPath('data.archived_at', null);
        $this->deleteJson("/api/saving-goals/$id")->assertStatus(422);
    }
}
