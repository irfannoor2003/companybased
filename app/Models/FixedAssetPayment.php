<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One scheduled payment for a fixed asset: the full price, a down payment, or
 * an installment. `paid_at` is set when the money actually left an account;
 * the bank transaction it posted is stamped for reversal.
 */
class FixedAssetPayment extends Model
{
    protected $fillable = [
        'fixed_asset_id', 'bank_account_id', 'due_date', 'amount',
        'paid_at', 'bank_transaction_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function bankTransaction(): BelongsTo
    {
        return $this->belongsTo(BankTransaction::class, 'bank_transaction_id');
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }
}
