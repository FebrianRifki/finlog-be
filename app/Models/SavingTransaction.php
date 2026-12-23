<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavingTransaction extends Model
{
    protected $fillable = ['type', 'amount', 'transaction_date', 'description', 'idempotency_key', 'reversal_of'];

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
