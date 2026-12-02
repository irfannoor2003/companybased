<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\FiscalPeriod;
use App\Models\SalesCustomer;
use App\Models\Supplier;
use App\Services\Accounting\FiscalPeriodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AddBusinessController extends Controller
{
    public function __construct(private readonly FiscalPeriodService $periods) {}

    public function create(): View
    {
        $this->authorizePermission('settings.company.manage');

        return view('settings.add-business');
    }

    /**
     * Start a new business, blank or seeded from the balances of the previous
     * year.
     *
     * The new business gets its own fiscal calendar — twelve open periods, one
     * per month of the year it starts in — and, when the operator chose to copy,
     * its customers and suppliers open at the balances the previous year closed
     * at. Only balances are copied: no historical documents cross over, which is
     * the point of a new business that starts clean but standing.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizePermission('settings.company.manage');

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:255'],
            'mode' => ['required', 'in:blank,copy'],
            'source_date' => ['nullable', 'date'],
        ]);

        $sourceDate = $validated['source_date'] ?? null
            ? Carbon::parse($validated['source_date'])->startOfDay()
            : now()->subYear()->startOfDay();

        // A new business opens with its own calendar: twelve open periods, one
        // per month of the year it starts in. Start after the last existing
        // period so we never overlap one that was already created (e.g. from a
        // previous "Add Business" click or manual entry).
        $lastEnd = FiscalPeriod::query()->max('end_date');
        $from = $lastEnd ? Carbon::parse($lastEnd) : $sourceDate->copy()->addYear();

        $this->periods->generateMonths($from, 12);

        if ($validated['mode'] === 'copy') {
            $this->copyBalances($sourceDate);
        }

        return redirect()
            ->route('settings.add-business')
            ->with('success', 'Added the new business "'.$validated['business_name'].'".');
    }

    /**
     * Carry the closing balances of the source year forward as opening balances
     * of the new business. Balances only — no documents are copied, so the new
     * business starts standing but without history.
     */
    private function copyBalances(Carbon $sourceDate): void
    {
        SalesCustomer::query()->get()->each(function (SalesCustomer $customer) use ($sourceDate): void {
            $balance = (float) $customer->balance();

            if ($balance == 0.0) {
                return;
            }

            $customer->update([
                'opening_balance' => $balance,
                'opening_balance_date' => $sourceDate->toDateString(),
            ]);
        });

        Supplier::query()->get()->each(function (Supplier $supplier) use ($sourceDate): void {
            $balance = (float) $supplier->balance();

            if ($balance == 0.0) {
                return;
            }

            $supplier->update([
                'opening_balance' => $balance,
                'opening_balance_date' => $sourceDate->toDateString(),
            ]);
        });
    }
}
