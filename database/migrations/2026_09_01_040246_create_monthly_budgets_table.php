<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period'); // Disimpan sebagai YYYY-MM-01 (misal 2026-09-01)
            $table->unsignedBigInteger('income_amount')->default(0);
            $table->timestamps();
            $table->softDeletes();

            // Memastikan 1 user hanya punya 1 record budget per bulan
            $table->unique(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_budgets');
    }
};
