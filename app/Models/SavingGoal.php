<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingGoal extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'name', 'target_amount', 'target_date', 'description'];

    protected $appends = ['balance', 'completed'];

    protected function casts(): array
    {
        return ['target_amount' => 'integer'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(SavingTransaction::class);
    }

    public function getBalanceAttribute(): int
    {
        return (int) $this->deposits_sum - (int) $this->withdrawals_sum;
    }

    public function getCompletedAttribute(): bool
    {
        return $this->balance >= $this->target_amount;
    }

    public function scopeWithBalance(Builder $query): void
    {
        $query->withSum(['movements as deposits_sum' => fn ($q) => $q->where('type', 'deposit')], 'amount')
            ->withSum(['movements as withdrawals_sum' => fn ($q) => $q->where('type', 'withdrawal')], 'amount');
    }
}
