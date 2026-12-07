<?php

namespace Tests\Feature;

use App\Models\AllocationItem;
use App\Models\BudgetAllocation;
use App\Models\Category;
use App\Models\MonthlyBudget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetAllocationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_budget_allocations(): void
    {
        $response = $this->getJson('/api/budget-allocations');
        $response->assertStatus(401);
    }

    public function test_user_can_list_own_budget_allocations(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $mb1 = MonthlyBudget::create(['user_id' => $user1->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $mb2 = MonthlyBudget::create(['user_id' => $user2->id, 'period' => '2026-09-01', 'income_amount' => 6000000]);

        $cat1 = Category::create(['user_id' => $user1->id, 'name' => 'Living']);
        $cat2 = Category::create(['user_id' => $user2->id, 'name' => 'Tech']);

        $item1 = AllocationItem::create(['category_id' => $cat1->id, 'name' => 'Rent']);
        $item2 = AllocationItem::create(['category_id' => $cat2->id, 'name' => 'Server']);

        BudgetAllocation::create([
            'monthly_budget_id'  => $mb1->id,
            'allocation_item_id' => $item1->id,
            'target_amount'      => 1500000,
        ]);

        BudgetAllocation::create([
            'monthly_budget_id'  => $mb2->id,
            'allocation_item_id' => $item2->id,
            'target_amount'      => 500000,
        ]);

        $response = $this->actingAs($user1, 'sanctum')->getJson('/api/budget-allocations');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Budget allocations retrieved successfully',
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.target_amount', 1500000)
            ->assertJsonPath('data.0.allocation_item.name', 'Rent');
    }

    public function test_user_can_create_budget_allocation(): void
    {
        $user = User::factory()->create();
        $mb = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user->id, 'name' => 'Bills']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Internet']);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/budget-allocations', [
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Budget allocation created successfully',
                'data' => [
                    'monthly_budget_id'  => $mb->id,
                    'allocation_item_id' => $item->id,
                    'target_amount'      => 300000,
                ],
            ]);

        $this->assertDatabaseHas('budget_allocations', [
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);
    }

    public function test_cannot_create_duplicate_budget_allocation_in_same_month(): void
    {
        $user = User::factory()->create();
        $mb = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user->id, 'name' => 'Bills']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Internet']);

        BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/budget-allocations', [
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 400000,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed',
            ]);
    }

    public function test_user_cannot_create_budget_allocation_with_other_users_monthly_budget(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $mb2 = MonthlyBudget::create(['user_id' => $user2->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat1 = Category::create(['user_id' => $user1->id, 'name' => 'Bills']);
        $item1 = AllocationItem::create(['category_id' => $cat1->id, 'name' => 'Internet']);

        $response = $this->actingAs($user1, 'sanctum')->postJson('/api/budget-allocations', [
            'monthly_budget_id'  => $mb2->id,
            'allocation_item_id' => $item1->id,
            'target_amount'      => 300000,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed',
            ]);
    }

    public function test_user_can_show_budget_allocation(): void
    {
        $user = User::factory()->create();
        $mb = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user->id, 'name' => 'Bills']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Internet']);
        $ba = BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson("/api/budget-allocations/{$ba->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id'            => $ba->id,
                    'target_amount' => 300000,
                ],
            ]);
    }

    public function test_user_cannot_show_other_users_budget_allocation(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $mb = MonthlyBudget::create(['user_id' => $user2->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user2->id, 'name' => 'Bills']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Internet']);
        $ba = BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);

        $response = $this->actingAs($user1, 'sanctum')->getJson("/api/budget-allocations/{$ba->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Budget allocation not found',
            ]);
    }

    public function test_user_can_update_budget_allocation(): void
    {
        $user = User::factory()->create();
        $mb = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user->id, 'name' => 'Bills']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Internet']);
        $ba = BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/budget-allocations/{$ba->id}", [
            'target_amount' => 450000,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id'            => $ba->id,
                    'target_amount' => 450000,
                ],
            ]);

        $this->assertDatabaseHas('budget_allocations', [
            'id'            => $ba->id,
            'target_amount' => 450000,
        ]);
    }

    public function test_user_can_delete_budget_allocation(): void
    {
        $user = User::factory()->create();
        $mb = MonthlyBudget::create(['user_id' => $user->id, 'period' => '2026-09-01', 'income_amount' => 5000000]);
        $cat = Category::create(['user_id' => $user->id, 'name' => 'Bills']);
        $item = AllocationItem::create(['category_id' => $cat->id, 'name' => 'Internet']);
        $ba = BudgetAllocation::create([
            'monthly_budget_id'  => $mb->id,
            'allocation_item_id' => $item->id,
            'target_amount'      => 300000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->deleteJson("/api/budget-allocations/{$ba->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Budget allocation deleted successfully',
            ]);

        $this->assertSoftDeleted('budget_allocations', [
            'id' => $ba->id,
        ]);
    }
}

