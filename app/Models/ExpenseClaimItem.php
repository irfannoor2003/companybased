<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a billing-style expense claim: a short description (what was
 * bought) and its price. The claim's total amount is the sum of these rows.
 */
class ExpenseClaimItem extends Model
{
    protected $fillable = ['expense_claim_id', 'expense_category_id', 'description', 'amount', 'sort_order'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    public function expenseClaim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }
}
