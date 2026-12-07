<?php

namespace Tests\Feature;

use App\Models\AllocationItem;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllocationItemApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_access_allocation_items(): void
    {
        $response = $this->getJson('/api/allocation-items');
        $response->assertStatus(401);
    }

    public function test_user_can_list_own_allocation_items(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $cat1 = Category::create(['user_id' => $user1->id, 'name' => 'Living']);
        $cat2 = Category::create(['user_id' => $user2->id, 'name' => 'Shopping']);

        AllocationItem::create(['category_id' => $cat1->id, 'name' => 'Rent']);
        AllocationItem::create(['category_id' => $cat2->id, 'name' => 'Clothes']);

        $response = $this->actingAs($user1, 'sanctum')->getJson('/api/allocation-items');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Allocation items retrieved successfully',
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Rent')
            ->assertJsonPath('data.0.category.name', 'Living');
    }

    public function test_user_can_create_allocation_item_under_own_category(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['user_id' => $user->id, 'name' => 'Utilities']);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/allocation-items', [
            'category_id' => $category->id,
            'name'        => 'Electricity',
        ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Allocation item created successfully',
                'data' => [
                    'name' => 'Electricity',
                    'category_id' => $category->id,
                ],
            ]);

        $this->assertDatabaseHas('allocation_items', [
            'category_id' => $category->id,
            'name'        => 'Electricity',
        ]);
    }

    public function test_user_cannot_create_allocation_item_under_other_users_category(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $cat2 = Category::create(['user_id' => $user2->id, 'name' => 'Secret Category']);

        $response = $this->actingAs($user1, 'sanctum')->postJson('/api/allocation-items', [
            'category_id' => $cat2->id,
            'name'        => 'Hacking',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed',
            ]);
    }

    public function test_user_can_show_allocation_item(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['user_id' => $user->id, 'name' => 'Food']);
        $item = AllocationItem::create(['category_id' => $category->id, 'name' => 'Groceries']);

        $response = $this->actingAs($user, 'sanctum')->getJson("/api/allocation-items/{$item->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $item->id,
                    'name' => 'Groceries',
                    'category' => [
                        'id' => $category->id,
                        'name' => 'Food',
                    ],
                ],
            ]);
    }

    public function test_user_cannot_show_other_users_allocation_item(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $category = Category::create(['user_id' => $user2->id, 'name' => 'Food']);
        $item = AllocationItem::create(['category_id' => $category->id, 'name' => 'Groceries']);

        $response = $this->actingAs($user1, 'sanctum')->getJson("/api/allocation-items/{$item->id}");

        $response->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'Allocation item not found',
            ]);
    }

    public function test_user_can_update_allocation_item(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['user_id' => $user->id, 'name' => 'Food']);
        $item = AllocationItem::create(['category_id' => $category->id, 'name' => 'Old Item']);

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/allocation-items/{$item->id}", [
            'name' => 'Updated Item',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $item->id,
                    'name' => 'Updated Item',
                ],
            ]);

        $this->assertDatabaseHas('allocation_items', [
            'id' => $item->id,
            'name' => 'Updated Item',
        ]);
    }

    public function test_user_can_delete_allocation_item(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['user_id' => $user->id, 'name' => 'Food']);
        $item = AllocationItem::create(['category_id' => $category->id, 'name' => 'To Delete']);

        $response = $this->actingAs($user, 'sanctum')->deleteJson("/api/allocation-items/{$item->id}");

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Allocation item deleted successfully',
            ]);

        $this->assertSoftDeleted('allocation_items', [
            'id' => $item->id,
        ]);
    }
}

