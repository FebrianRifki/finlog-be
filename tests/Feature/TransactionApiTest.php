<?php

namespace Tests\Feature;

use App\Models\AllocationItem;
use App\Models\BudgetAllocation;
use App\Models\Category;
use App\Models\MonthlyBudget;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_transactions(): void
    {
        $response = $this->getJson('/api/transactions');
        $response->assertStatus(401);
    }

    public function test_user_can_list_own_transactions(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        Transaction::create([
            'user_id'          => $user1->id,
            'name'             => 'Lunch',
            'type'             => 'expense',
            'amount'           => 35000,
            'transaction_date' => '2026-09-02',
        ]);

        Transaction::create([
            'user_id'          => $user2->id,
            'name'             => 'Dinner',
            'type'             => 'expense',
            'amount'           => 60000,
            'transaction_date' => '2026-09-02',
        ]);

        $response = $this->actingAs($user1, 'sanctum')->getJson('/api/transactions');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Transactions retrieved successfully',
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Lunch');
    }

    public function test_user_can_filter_transactions_by_type_and_date(): void
    {
        $user = User::factory()->create();

        Transaction::create([
            'user_id'          => $user->id,
            'name'             => 'Salary',
            'type'             => 'income',
            'amount'           => 10000000,
            'transaction_date' => '2026-09-01',
        ]);

        Transaction::create([
            'user_id'          => $user->id,
            'name'             => 'Coffee',
            'type'             => 'expense',
            'amount'           => 25000,
            'transaction_date' => '2026-09-02',
        ]);

        $incomeRes = $this->actingAs($user, 'sanctum')->getJson('/api/transactions?type=income');
        $incomeRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Salary');

        $dateRes = $this->actingAs($user, 'sanctum')->getJson('/api/transactions?start_date=2026-09-02&end_date=2026-09-02');
        $dateRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Coffee');
    }

    public function test_user_can_create_transaction(): void
    {
        $user = User::factory()->create();
        $mb = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user->id, 'name' => 'Food']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Meals']);
        $ba = BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 1000000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/transactions', [
            'name'                 => 'Nasi Goreng',
            'type'                 => 'expense',
            'amount'               => 20000,
            'transaction_date'     => '2026-09-05',
            'budget_allocation_id' => $ba->id,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Transaction created successfully',
                'data' => [
                    'name'                 => 'Nasi Goreng',
                    'type'                 => 'expense',
                    'amount'               => 20000,
                    'user_id'              => $user->id,
                    'budget_allocation_id' => $ba->id,
                ],
            ]);

        $this->assertDatabaseHas('transactions', [
            'user_id'              => $user->id,
            'name'                 => 'Nasi Goreng',
            'amount'               => 20000,
            'budget_allocation_id' => $ba->id,
        ]);
    }

    public function test_user_cannot_create_transaction_with_other_users_budget_allocation(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $mb = MonthlyBudget::create(['user_id' => $user2->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user2->id, 'name' => 'Food']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Meals']);
        $ba = BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 1000000,
        ]);

        $response = $this->actingAs($user1, 'sanctum')->postJson('/api/transactions', [
            'name'                 => 'Fraud',
            'type'                 => 'expense',
            'amount'               => 50000,
            'transaction_date'     => '2026-09-05',
            'budget_allocation_id' => $ba->id,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed',
            ]);
    }

    public function test_user_can_show_transaction(): void
    {
        $user = User::factory()->create();
        $trx = Transaction::create([
            'user_id'          => $user->id,
            'name'             => 'Coffee',
            'type'             => 'expense',
            'amount'           => 18000,
            'transaction_date' => '2026-09-02',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson("/api/transactions/{$trx->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id'     => $trx->id,
                    'name'   => 'Coffee',
                    'amount' => 18000,
                ],
            ]);
    }

    public function test_user_cannot_show_other_users_transaction(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $trx = Transaction::create([
            'user_id'          => $user2->id,
            'name'             => 'Coffee',
            'type'             => 'expense',
            'amount'           => 18000,
            'transaction_date' => '2026-09-02',
        ]);

        $response = $this->actingAs($user1, 'sanctum')->getJson("/api/transactions/{$trx->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Transaction not found',
            ]);
    }

    public function test_user_can_update_transaction(): void
    {
        $user = User::factory()->create();
        $trx = Transaction::create([
            'user_id'          => $user->id,
            'name'             => 'Old Name',
            'type'             => 'expense',
            'amount'           => 10000,
            'transaction_date' => '2026-09-02',
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/transactions/{$trx->id}", [
            'name'   => 'New Name',
            'amount' => 25000,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id'     => $trx->id,
                    'name'   => 'New Name',
                    'amount' => 25000,
                ],
            ]);

        $this->assertDatabaseHas('transactions', [
            'id'     => $trx->id,
            'name'   => 'New Name',
            'amount' => 25000,
        ]);
    }

    public function test_user_can_delete_transaction(): void
    {
        $user = User::factory()->create();
        $trx = Transaction::create([
            'user_id'          => $user->id,
            'name'             => 'To Delete',
            'type'             => 'expense',
            'amount'           => 10000,
            'transaction_date' => '2026-09-02',
        ]);

        $response = $this->actingAs($user, 'sanctum')->deleteJson("/api/transactions/{$trx->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Transaction deleted successfully',
            ]);

        $this->assertSoftDeleted('transactions', [
            'id' => $trx->id,
        ]);
    }

    public function test_optional_expense_details_and_totals(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        $expense = ['name' => 'Minimarket', 'type' => 'expense', 'transaction_date' => '2026-12-21'];
        $items = [
            ['name' => 'Air', 'quantity' => 1, 'unit_price' => 3000],
            ['name' => 'Chips', 'quantity' => 1, 'unit_price' => 7000],
        ];
        $id = $this->postJson('/api/transactions', $expense + ['description' => 'Bekal', 'items' => $items])
            ->assertCreated()->assertJsonPath('data.amount', 10000)->json('data.id');
        $url = "/api/transactions/$id";
        $this->getJson('/api/transactions')->assertJsonPath('data.0.items.1.name', 'Chips');
        $this->getJson($url)->assertJsonPath('data.description', 'Bekal');
        $this->patchJson($url, ['amount' => 1])->assertStatus(422);
        $this->patchJson($url, ['description' => null])->assertJsonCount(2, 'data.items')->assertJsonPath('data.description', null);
        $items[0]['quantity'] = 2;
        $this->patchJson($url, ['items' => $items, 'amount' => 1])->assertJsonPath('data.amount', 13000);
        $this->patchJson($url, ['items' => []])->assertJsonPath('data.items', [])->assertJsonPath('data.amount', 13000);
        $this->assertDatabaseCount('transaction_items', 0);
        $this->postJson('/api/transactions', $expense + ['amount' => 5])->assertCreated()->assertJsonPath('data.items', []);
        $this->postJson('/api/transactions', $expense)->assertStatus(422);
        $this->patchJson($url, ['type' => 'income', 'items' => $items])->assertStatus(422);
        $items[0]['quantity'] = 0;
        $this->patchJson($url, ['items' => $items])->assertStatus(422);
    }
}
