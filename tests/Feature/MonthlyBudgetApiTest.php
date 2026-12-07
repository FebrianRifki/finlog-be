<?php

namespace Tests\Feature;

use App\Models\MonthlyBudget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyBudgetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_monthly_budgets(): void
    {
        $response = $this->getJson('/api/monthly-budgets');
        $response->assertStatus(401);
    }

    public function test_user_can_list_own_monthly_budgets(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        MonthlyBudget::create([
            'user_id'       => $user1->id,
            'period'        => '2026-09-01',
            'income_amount' => 5000000,
        ]);

        MonthlyBudget::create([
            'user_id'       => $user2->id,
            'period'        => '2026-09-01',
            'income_amount' => 8000000,
        ]);

        $response = $this->actingAs($user1, 'sanctum')->getJson('/api/monthly-budgets');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Monthly budgets retrieved successfully',
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.income_amount', 5000000);
    }

    public function test_user_can_create_monthly_budget(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/monthly-budgets', [
            'period'        => '2026-10-15',
            'income_amount' => 6000000,
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Monthly budget created successfully',
                'data' => [
                    'user_id'       => $user->id,
                    'period'        => '2026-10-01T00:00:00.000000Z',
                    'income_amount' => 6000000,
                ],
            ]);

        $this->assertDatabaseHas('monthly_budgets', [
            'user_id'       => $user->id,
            'income_amount' => 6000000,
        ]);
    }

    public function test_cannot_create_duplicate_monthly_budget_for_same_period(): void
    {
        $user = User::factory()->create();

        MonthlyBudget::create([
            'user_id'       => $user->id,
            'period'        => '2026-10-01',
            'income_amount' => 5000000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/monthly-budgets', [
            'period'        => '2026-10-20',
            'income_amount' => 7000000,
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed',
            ]);
    }

    public function test_user_can_show_monthly_budget(): void
    {
        $user = User::factory()->create();
        $budget = MonthlyBudget::create([
            'user_id'       => $user->id,
            'period'        => '2026-10-01',
            'income_amount' => 5000000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson("/api/monthly-budgets/{$budget->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id'            => $budget->id,
                    'income_amount' => 5000000,
                ],
            ]);
    }

    public function test_user_cannot_show_other_users_monthly_budget(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $budget = MonthlyBudget::create([
            'user_id'       => $user2->id,
            'period'        => '2026-10-01',
            'income_amount' => 5000000,
        ]);

        $response = $this->actingAs($user1, 'sanctum')->getJson("/api/monthly-budgets/{$budget->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Monthly budget not found',
            ]);
    }

    public function test_user_can_update_monthly_budget(): void
    {
        $user = User::factory()->create();
        $budget = MonthlyBudget::create([
            'user_id'       => $user->id,
            'period'        => '2026-10-01',
            'income_amount' => 5000000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/monthly-budgets/{$budget->id}", [
            'income_amount' => 7500000,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id'            => $budget->id,
                    'income_amount' => 7500000,
                ],
            ]);

        $this->assertDatabaseHas('monthly_budgets', [
            'id'            => $budget->id,
            'income_amount' => 7500000,
        ]);
    }

    public function test_user_can_delete_monthly_budget(): void
    {
        $user = User::factory()->create();
        $budget = MonthlyBudget::create([
            'user_id'       => $user->id,
            'period'        => '2026-10-01',
            'income_amount' => 5000000,
        ]);

        $response = $this->actingAs($user, 'sanctum')->deleteJson("/api/monthly-budgets/{$budget->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Monthly budget deleted successfully',
            ]);

        $this->assertSoftDeleted('monthly_budgets', [
            'id' => $budget->id,
        ]);
    }
}
