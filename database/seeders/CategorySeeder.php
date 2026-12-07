<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            'salary',
            'freelance',
            'investment',
            'bonus',
            'housing',
            'transportation',
            'food',
            'utilities',
            'entertainment',
            'personal_care',
            'debt',
            'other'
        ];

        foreach ($categories as $category) {
            DB::table('categories')->insert([
                'user_id' => 1,
                'name' => $category,
            ]);
        }
    }
}
