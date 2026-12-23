<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saving_goals', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->unsignedBigInteger('target_amount');
            $t->date('target_date')->nullable();
            $t->text('description')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('saving_transactions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('saving_goal_id')->constrained()->restrictOnDelete();
            $t->enum('type', ['deposit', 'withdrawal']);
            $t->unsignedBigInteger('amount');
            $t->date('transaction_date');
            $t->text('description')->nullable();
            $t->uuid('idempotency_key');
            $t->unique(['saving_goal_id', 'idempotency_key']);
            $t->foreignId('reversal_of')->nullable()->unique()->constrained('saving_transactions')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::table('budget_allocations', function (Blueprint $t): void {
            $t->foreignId('converted_saving_goal_id')->nullable()->constrained('saving_goals')->restrictOnDelete();
            $t->timestamp('converted_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('saving_goals')->exists()) {
            throw new RuntimeException('Preserve savings data before rollback.');
        }
        Schema::table('budget_allocations', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('converted_saving_goal_id');
            $t->dropColumn('converted_at');
        });
        Schema::dropIfExists('saving_transactions');
        Schema::dropIfExists('saving_goals');
    }
};
