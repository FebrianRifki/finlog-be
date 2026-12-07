<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransactionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('transactions')->insert([
            'user_id' => 1,
            'budget_allocation_id' => 1,
            'name' => 'salary',
            'type' => 'income',
            'amount' => 1000,
            'transaction_date' => '2024-01-01',
        ]);
    }
}
