<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_budget_id')->constrained()->cascadeOnDelete();
            $table->foreignId('allocation_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('target_amount')->default(0);
            $table->timestamps();
            $table->softDeletes();

            // Mencegah duplicate item pos pada bulan yang sama
            $table->unique(['monthly_budget_id', 'allocation_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_allocations');
    }
};
