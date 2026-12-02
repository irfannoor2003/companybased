<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use Auditable;
    use SoftDeletes;

    protected $fillable = [
        'company_name', 'short_code', 'contact_name', 'email', 'phone', 'mobile',
        'address', 'city', 'country', 'tax_number', 'payment_terms',
        'opening_balance', 'opening_balance_date',
        'currency', 'is_active', 'notes',
    ];

    protected $auditModule = 'suppliers';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'opening_balance' => 'decimal:2',
            'opening_balance_date' => 'date',
        ];
    }

    public function purchaseQuotes(): HasMany
    {
        return $this->hasMany(PurchaseQuote::class, 'supplier_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_id');
    }

    public function purchaseInvoices(): HasMany
    {
        return $this->hasMany(PurchaseInvoice::class, 'supplier_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class, 'supplier_id');
    }

    public function debitNotes(): HasMany
    {
        return $this->hasMany(DebitNote::class, 'supplier_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('company_name', 'like', "%{$term}%")
                ->orWhere('short_code', 'like', "%{$term}%")
                ->orWhere('contact_name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('tax_number', 'like', "%{$term}%");
        });
    }

    /**
     * The balance the supplier already owed before their first purchase document
     * in this system was created.
     *
     * Stored signed rather than as an amount plus a direction flag: a single
     * value cannot be persisted as a positive number with a contradicting
     * "credit" flag, which is the failure mode that silently flips a sign.
     *
     * The opening figure belongs inside the balance, not alongside it — it is
     * the payable the supplier carried before their first bill here, so leaving
     * it out made every balance and every ledger wrong by that amount.
     */
    public function openingBalance(): float
    {
        return round((float) $this->opening_balance, 2);
    }

    /**
     * Outstanding payable = opening balance + purchase invoice totals - payments -
     * applied debit notes.
     *
     * `paid` invoices are counted on purpose. They used to be excluded, on the
     * reasoning that a settled bill is no longer owed — but the payments that
     * settled them were still subtracted, so a supplier who had been paid in
     * full showed a negative balance equal to every invoice ever paid. The
     * company believed it owed money to each supplier it had already paid.
     *
     * Money is converted to base currency per row, for the same reason as
     * SalesCustomer::balance(): summing `total` across bills in different
     * currencies produced a figure that is not a quantity of anything. Each
     * amount is multiplied by its own snapshotted `exchange_rate` first.
     */
    public function balance(): float
    {
        $year = FiscalYear::current();

        if ($year) {
            return $this->balanceForYear($year);
        }

        $invoices = $this->purchaseInvoices()
            ->whereIn('status', ['sent', 'partially_paid', 'overdue', 'paid']);

        $billed = (float) $invoices
            ->selectRaw('COALESCE(SUM(total * COALESCE(exchange_rate, 1)), 0) AS total')
            ->value('total');

        $paid = (float) $this->payments()
            ->selectRaw('COALESCE(SUM(amount * COALESCE(exchange_rate, 1)), 0) AS total')
            ->value('total');

        $credited = (float) $this->debitNotes()
            ->selectRaw('COALESCE(SUM(applied_amount * COALESCE(exchange_rate, 1)), 0) AS total')
            ->value('total');

        return round($this->openingBalance() + $billed - $paid - $credited, 2);
    }

    /**
     * Balance within a single fiscal year: that year's opening balance plus
     * all documents dated inside it.
     */
    protected function balanceForYear(FiscalYear $year): float
    {
        $opening = YearOpeningBalance::for($year->id, 'supplier', $this->id);

        $billed = (float) $this->purchaseInvoices()
            ->whereBetween('issue_date', [$year->start_date, $year->end_date])
            ->whereIn('status', ['sent', 'partially_paid', 'overdue', 'paid'])
            ->selectRaw('COALESCE(SUM(total * COALESCE(exchange_rate, 1)), 0) AS total')
            ->value('total') ?: 0.0;

        $paid = (float) $this->payments()
            ->whereBetween('payment_date', [$year->start_date, $year->end_date])
            ->selectRaw('COALESCE(SUM(amount * COALESCE(exchange_rate, 1)), 0) AS total')
            ->value('total') ?: 0.0;

        $credited = (float) $this->debitNotes()
            ->whereBetween('issue_date', [$year->start_date, $year->end_date])
            ->selectRaw('COALESCE(SUM(applied_amount * COALESCE(exchange_rate, 1)), 0) AS total')
            ->value('total') ?: 0.0;

        return round($opening + $billed - $paid - $credited, 2);
    }
}
