<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\FiscalYear;
use App\Models\SalesCustomer;
use App\Models\Supplier;
use App\Models\YearOpeningBalance;
use App\Services\Accounting\FiscalPeriodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class FiscalYearController extends Controller
{
    public function __construct(private readonly FiscalPeriodService $periods) {}

    public function index(): View
    {
        $years = FiscalYear::query()
            ->withCount('periods')
            ->orderByDesc('start_date')
            ->get();

        return view('settings.fiscal_years.index', compact('years'));
    }

    public function create(): View
    {
        return view('settings.fiscal_years.create');
    }

    /**
     * Create a new fiscal year. When copying balances, the closing balances of
     * the previous year (customers, suppliers, bank accounts) are carried into
     * the new year as opening balances — balances only, no historical documents
     * cross over.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:20', 'unique:fiscal_years,name'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'mode' => ['required', 'in:blank,copy'],
            'source_year_id' => ['nullable', 'exists:fiscal_years,id'],
        ]);

        if (FiscalYear::where('is_current', true)->exists()) {
            FiscalYear::where('is_current', true)->update(['is_current' => false]);
        }

        $year = FiscalYear::create(array_merge($validated, ['is_current' => true]));

        // Twelve open periods, one per month of the new year.
        $cursor = Carbon::parse($validated['start_date'])->copy()->startOfMonth();
        $end = Carbon::parse($validated['end_date'])->copy()->endOfMonth();

        while ($cursor <= $end) {
            $this->periods->create([
                'name' => $cursor->format('F Y'),
                'start_date' => $cursor->copy()->startOfMonth()->toDateString(),
                'end_date' => $cursor->copy()->endOfMonth()->toDateString(),
                'status' => 'open',
                'fiscal_year_id' => $year->id,
            ]);
            $cursor = $cursor->copy()->addMonthNoOverflow();
        }

        if ($validated['mode'] === 'copy' && $validated['source_year_id']) {
            $this->copyBalances($validated['source_year_id'], $year->id);
        }

        return redirect()
            ->route('settings.fiscal_years.index')
            ->with('status', 'Created fiscal year '.$year->name.'.');
    }

    /**
     * Switch the active year context so balances, ledgers and statements are
     * scoped to that year's periods plus its opening balances.
     */
    public function switch(Request $request): RedirectResponse
    {
        $request->validate([
            'fiscal_year_id' => ['required', 'exists:fiscal_years,id'],
        ]);

        $year = FiscalYear::find($request->fiscal_year_id);

        $request->session()->put('active_fiscal_year_id', $year->id);

        FiscalYear::where('is_current', true)->update(['is_current' => false]);
        $year->update(['is_current' => true]);

        return back()->with('status', 'Now viewing fiscal year '.$year->name.'.');
    }

    /**
     * Close a year: copy each entity's closing balance into the next year as
     * its opening balance, then mark this year closed.
     */
    public function close(Request $request, FiscalYear $year): RedirectResponse
    {
        if ($year->is_closed) {
            return back()->with('error', 'Year '.$year->name.' is already closed.');
        }

        if (! $year->end_date) {
            return back()->with('error', 'Year '.$year->name.' has no end date and cannot be closed.');
        }

        $nextYear = FiscalYear::where('start_date', '>=', $year->end_date->addDay())
            ->where('start_date', '<=', $year->end_date->addYear()->endOfYear())
            ->first();

        if ($nextYear) {
            $this->copyClosingBalances($year->id, $nextYear->id);
        }

        $year->update(['is_closed' => true]);

        return back()->with('status', 'Closed fiscal year '.$year->name.'. Balances carried to next year.');
    }

    /**
     * Carry closing balances from $fromYear into $toYear as opening balances.
     * Balances only — no documents cross over.
     */
    private function copyClosingBalances(int $fromYearId, int $toYearId): void
    {
        $toYear = FiscalYear::find($toYearId);

        SalesCustomer::query()->get()->each(function (SalesCustomer $customer) use ($fromYearId, $toYearId): void {
            $balance = $this->balanceForYear($customer, 'customer', $fromYearId);
            if ($balance == 0.0) {
                return;
            }

            YearOpeningBalance::updateOrCreate(
                ['fiscal_year_id' => $toYearId, 'entity_type' => 'customer', 'entity_id' => $customer->id],
                ['amount' => $balance, 'currency' => $customer->currency ?: 'USD', 'updated_at' => now()],
            );
        });

        Supplier::query()->get()->each(function (Supplier $supplier) use ($fromYearId, $toYearId): void {
            $balance = $this->balanceForYear($supplier, 'supplier', $fromYearId);
            if ($balance == 0.0) {
                return;
            }

            YearOpeningBalance::updateOrCreate(
                ['fiscal_year_id' => $toYearId, 'entity_type' => 'supplier', 'entity_id' => $supplier->id],
                ['amount' => $balance, 'currency' => $supplier->currency ?: 'USD', 'updated_at' => now()],
            );
        });

        BankAccount::query()->get()->each(function (BankAccount $account) use ($fromYearId, $toYearId): void {
            $balance = $this->balanceForYear($account, 'bank_account', $fromYearId);
            if ($balance == 0.0) {
                return;
            }

            YearOpeningBalance::updateOrCreate(
                ['fiscal_year_id' => $toYearId, 'entity_type' => 'bank_account', 'entity_id' => $account->id],
                ['amount' => $balance, 'currency' => $account->currency ?: 'USD', 'updated_at' => now()],
            );
        });
    }

    /**
     * Copy balances from a source year into the newly created year.
     */
    private function copyBalances(int $fromYearId, int $toYearId): void
    {
        $this->copyClosingBalances($fromYearId, $toYearId);
    }

    /**
     * An entity's closing balance within a given year: opening balance (from
     * year_opening_balances) plus all documents dated inside that year.
     */
    private function balanceForYear(mixed $entity, string $entityType, int $yearId): float
    {
        $year = FiscalYear::find($yearId);

        $opening = YearOpeningBalance::where('fiscal_year_id', $yearId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entity->id)
            ->value('amount') ?? 0.0;

        $start = $year->start_date;
        $end = $year->end_date;

        switch ($entityType) {
            case 'customer':
                $billed = (float) $entity->invoices()
                    ->whereBetween('issue_date', [$start, $end])
                    ->whereIn('status', ['sent', 'partially_paid', 'overdue', 'paid'])
                    ->selectRaw('COALESCE(SUM(total * COALESCE(exchange_rate, 1)), 0)')
                    ->value('total') ?: 0.0;

                $paid = (float) $entity->payments()
                    ->whereBetween('payment_date', [$start, $end])
                    ->selectRaw('COALESCE(SUM(amount * COALESCE(exchange_rate, 1)), 0)')
                    ->value('total') ?: 0.0;

                $credited = (float) $entity->creditNotes()
                    ->whereBetween('issue_date', [$start, $end])
                    ->selectRaw('COALESCE(SUM(applied_amount * COALESCE(exchange_rate, 1)), 0)')
                    ->value('total') ?: 0.0;

                return round($opening + $billed - $paid - $credited, 2);

            case 'supplier':
                $billed = (float) $entity->purchaseInvoices()
                    ->whereBetween('issue_date', [$start, $end])
                    ->whereIn('status', ['sent', 'partially_paid', 'overdue', 'paid'])
                    ->selectRaw('COALESCE(SUM(total * COALESCE(exchange_rate, 1)), 0)')
                    ->value('total') ?: 0.0;

                $paid = (float) $entity->payments()
                    ->whereBetween('payment_date', [$start, $end])
                    ->selectRaw('COALESCE(SUM(amount * COALESCE(exchange_rate, 1)), 0)')
                    ->value('total') ?: 0.0;

                $credited = (float) $entity->debitNotes()
                    ->whereBetween('issue_date', [$start, $end])
                    ->selectRaw('COALESCE(SUM(applied_amount * COALESCE(exchange_rate, 1)), 0)')
                    ->value('total') ?: 0.0;

                return round($opening + $billed - $paid - $credited, 2);

            case 'bank_account':
                $in = (float) $entity->transactions()
                    ->whereBetween('transaction_date', [$start, $end])
                    ->whereIn('type', ['deposit', 'transfer_in'])
                    ->sum('amount');
                $out = (float) $entity->transactions()
                    ->whereBetween('transaction_date', [$start, $end])
                    ->whereIn('type', ['withdrawal', 'transfer_out'])
                    ->sum('amount');

                return round($opening + $in - $out, 2);
        }

        return (float) $opening;
    }
}
