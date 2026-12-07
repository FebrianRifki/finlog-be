<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Nullable jika ada pengeluaran/pemasukan di luar pos alokasi rutin
            $table->foreignId('budget_allocation_id')->nullable()->constrained()->nullOnDelete();

            $table->string('name');
            $table->enum('type', ['expense', 'income'])->default('expense');
            $table->unsignedBigInteger('amount');
            $table->date('transaction_date');
            $table->timestamps();
            $table->softDeletes();

            // Indexing untuk query laporan bulanan agar cepat
            $table->index(['user_id', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
