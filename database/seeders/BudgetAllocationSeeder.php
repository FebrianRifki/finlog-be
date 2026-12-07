<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BudgetAllocationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('budget_allocations')->insert([
            'monthly_budget_id' => 1,
            'allocation_item_id' => 1,
            'target_amount' => 10000,
        ]);
    }
}
