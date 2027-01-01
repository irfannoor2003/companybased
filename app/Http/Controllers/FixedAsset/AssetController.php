<?php

namespace App\Http\Controllers\FixedAsset;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\FixedAsset;
use App\Models\FixedAssetPayment;
use App\Support\BankLedger;
use App\Support\ExportsCsv;
use App\Support\ExportsJson;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssetController extends Controller
{
    use ExportsCsv;
    use ExportsJson;

    public function index(Request $request): View
    {
        $assets = FixedAsset::query()
            ->when($request->filled('search'), fn ($q) => $q->search($request->search))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->category))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('purchase_date')
            ->paginate(20)
            ->withQueryString();

        $categories = FixedAsset::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        $stats = [
            'count' => FixedAsset::query()->count(),
            'cost' => round((float) FixedAsset::query()->sum('purchase_cost'), 2),
            'depreciation' => round((float) FixedAsset::query()->get()->sum(fn ($a) => $a->accumulatedDepreciation()), 2),
            'book_value' => round((float) FixedAsset::query()->get()->sum(fn ($a) => $a->bookValue()), 2),
        ];

        return view('fixed_assets.assets.index', compact('assets', 'categories', 'stats'));
    }

    public function create(): View
    {
        return view('fixed_assets.assets.create', [
            'bankAccounts' => BankAccount::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);
        $this->validatePaymentPlan($data);

        $asset = DB::transaction(function () use ($data): FixedAsset {
            $asset = FixedAsset::create([
                'asset_code' => next_document_number('fixed_asset', 'AST'),
                'name' => $data['name'],
                'category' => $data['category'] ?? null,
                'purchase_date' => $data['purchase_date'] ?? null,
                'purchase_cost' => (string) $data['purchase_cost'],
                'salvage_value' => (string) ($data['salvage_value'] ?? 0),
                'useful_life_months' => (int) $data['useful_life_months'],
                'depreciation_method' => $data['depreciation_method'],
                'depreciation_rate' => $data['depreciation_rate'] ?? null,
                'location' => $data['location'] ?? null,
                'department' => $data['department'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
                'supplier' => $data['supplier'] ?? null,
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ]);

            $this->createPaymentPlan($asset, $data);

            return $asset;
        });

        return redirect()->route('fixed_assets.assets.index')
            ->with('toasts', [['type' => 'success', 'message' => "Asset {$asset->asset_code} created."]]);
    }

    /**
     * Schedule how the asset is paid for, and post the money that left today.
     *
     * A purchase is either paid in full, or a down payment plus a run of
     * installments. Every row is kept even before it is paid, so the register
     * knows what is still owed; paying one posts the withdrawal from its
     * account (bank or cash, they are the same ledger).
     *
     * @param  array<string, mixed>  $data
     */
    private function createPaymentPlan(FixedAsset $asset, array $data): void
    {
        $mode = $data['payment_mode'] ?? 'none';

        if ($mode === 'none' || empty($data['bank_account_id'])) {
            return;
        }

        $cost = round((float) $data['purchase_cost'], 2);
        $accountId = (int) $data['bank_account_id'];
        $purchaseDate = $data['purchase_date'] ?? now()->toDateString();

        if ($mode === 'full') {
            $payment = $asset->payments()->create([
                'bank_account_id' => $accountId,
                'due_date' => $purchaseDate,
                'amount' => (string) $cost,
                'paid_at' => now(),
                'notes' => 'Paid in full',
            ]);
            BankLedger::postAssetPayment($payment);

            return;
        }

        $down = round((float) ($data['down_payment'] ?? 0), 2);

        if ($down > 0) {
            $payment = $asset->payments()->create([
                'bank_account_id' => $accountId,
                'due_date' => $purchaseDate,
                'amount' => (string) $down,
                'paid_at' => now(),
                'notes' => 'Down payment',
            ]);
            BankLedger::postAssetPayment($payment);
        }

        $remaining = round($cost - $down, 2);
        $count = (int) ($data['installment_count'] ?? 0);

        if ($remaining <= 0 || $count < 1) {
            return;
        }

        // Round each installment down to the cent; the last one absorbs the
        // rounding so the rows always add back to exactly what is owed.
        $each = floor(($remaining / $count) * 100) / 100;
        $firstDue = Carbon::parse($data['first_due_date'] ?? $purchaseDate);

        for ($i = 0; $i < $count; $i++) {
            $amount = $i === $count - 1
                ? round($remaining - $each * ($count - 1), 2)
                : $each;

            $asset->payments()->create([
                'bank_account_id' => $accountId,
                'due_date' => $firstDue->copy()->addMonthsNoOverflow($i)->toDateString(),
                'amount' => (string) $amount,
                'notes' => 'Installment '.($i + 1).' of '.$count,
            ]);
        }
    }

    /**
     * Pay one due installment: stamp it paid, then post the withdrawal.
     */
    public function payInstallment(FixedAssetPayment $payment): RedirectResponse
    {
        if ($payment->isPaid()) {
            return back()->with('toasts', [['type' => 'info', 'message' => 'That payment is already paid.']]);
        }

        if (! $payment->bank_account_id) {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'This payment has no account to pay from.']]);
        }

        DB::transaction(function () use ($payment): void {
            $payment->update(['paid_at' => now()]);
            BankLedger::postAssetPayment($payment->fresh());
        });

        return back()->with('toasts', [[
            'type' => 'success',
            'message' => 'Payment of '.money($payment->amount).' posted from '.($payment->bankAccount?->name ?? 'account').'.',
        ]]);
    }

    public function edit(FixedAsset $asset): View
    {
        $asset->load(['payments.bankAccount']);

        return view('fixed_assets.assets.edit', [
            'asset' => $asset,
            'bankAccounts' => BankAccount::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, FixedAsset $asset): RedirectResponse
    {
        $data = $this->validateData($request);

        // Once money has moved against the purchase price, changing it would
        // silently disagree with the payment rows, so the recorded cost stands.
        $cost = $asset->payments()->exists() ? (string) $asset->purchase_cost : (string) $data['purchase_cost'];

        $asset->update([
            'name' => $data['name'],
            'category' => $data['category'] ?? null,
            'purchase_date' => $data['purchase_date'] ?? null,
            'purchase_cost' => $cost,
            'salvage_value' => (string) ($data['salvage_value'] ?? 0),
            'useful_life_months' => (int) $data['useful_life_months'],
            'depreciation_method' => $data['depreciation_method'],
            'depreciation_rate' => $data['depreciation_rate'] ?? null,
            'location' => $data['location'] ?? null,
            'department' => $data['department'] ?? null,
            'serial_number' => $data['serial_number'] ?? null,
            'supplier' => $data['supplier'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('toasts', [['type' => 'success', 'message' => "Asset {$asset->asset_code} updated."]]);
    }

    public function destroy(FixedAsset $asset): RedirectResponse
    {
        DB::transaction(function () use ($asset): void {
            $asset->payments()->get()->each(
                fn (FixedAssetPayment $payment) => BankLedger::reversePayment($payment),
            );

            $asset->delete();
        });

        return redirect()->route('fixed_assets.assets.index')
            ->with('toasts', [['type' => 'success', 'message' => "Asset {$asset->asset_code} deleted."]]);
    }

    public function export(Request $request): StreamedResponse
    {
        $assets = FixedAsset::query()
            ->when($request->filled('search'), fn ($q) => $q->search($request->search))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->category))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('purchase_date')
            ->get();

        $rows = $assets->map(fn (FixedAsset $a) => [
            'asset_code' => $a->asset_code,
            'name' => $a->name,
            'category' => $a->category,
            'purchase_date' => $a->purchase_date?->format('Y-m-d'),
            'purchase_cost' => $a->purchase_cost,
            'salvage_value' => $a->salvage_value,
            'depreciation' => $a->accumulatedDepreciation(),
            'book_value' => $a->bookValue(),
            'status' => ucfirst(str_replace('_', ' ', $a->status)),
            'location' => $a->location,
        ]);

        $filename = 'fixed-assets-'.now()->format('Y-m-d').'.'.($request->query('format') === 'json' ? 'json' : 'csv');

        return $request->query('format') === 'json'
            ? $this->streamJson($filename, $rows)
            : $this->streamCsv($filename, ['Code', 'Name', 'Category', 'Purchase date', 'Cost', 'Salvage', 'Depreciation', 'Book value', 'Status', 'Location'], $rows->values());
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:190'],
            'purchase_date' => ['nullable', 'date'],
            'purchase_cost' => ['required', 'numeric', 'min:0'],
            'salvage_value' => ['nullable', 'numeric', 'min:0'],
            'useful_life_months' => ['required', 'integer', 'min:0'],
            'depreciation_method' => ['required', 'in:straight_line,reducing_balance'],
            'depreciation_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'location' => ['nullable', 'string', 'max:190'],
            'department' => ['nullable', 'string', 'max:190'],
            'serial_number' => ['nullable', 'string', 'max:190'],
            'supplier' => ['nullable', 'string', 'max:190'],
            'status' => ['required', 'in:in_use,stored,disposed'],
            'notes' => ['nullable', 'string', 'max:5000'],
            // How the purchase is paid: nothing tracked, in full, or a down
            // payment plus installments. The account is a bank or cash account.
            'payment_mode' => ['nullable', Rule::in(['none', 'full', 'installment'])],
            'bank_account_id' => ['nullable', Rule::exists('bank_accounts', 'id')->where('is_active', true)],
            'down_payment' => ['nullable', 'numeric', 'min:0'],
            'installment_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'first_due_date' => ['nullable', 'date'],
        ]);
    }

    /**
     * The payment plan only makes sense with an account, and its parts must
     * add up to the price.
     *
     * @param  array<string, mixed>  $data
     */
    private function validatePaymentPlan(array $data): void
    {
        $mode = $data['payment_mode'] ?? 'none';

        if ($mode === 'none') {
            return;
        }

        if (empty($data['bank_account_id'])) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Choose the bank or cash account the purchase is paid from.',
            ]);
        }

        if ($mode === 'installment') {
            $down = (float) ($data['down_payment'] ?? 0);

            if ($down > (float) $data['purchase_cost']) {
                throw ValidationException::withMessages([
                    'down_payment' => 'The down payment cannot be more than the purchase cost.',
                ]);
            }

            if ($down < (float) $data['purchase_cost'] && empty($data['installment_count'])) {
                throw ValidationException::withMessages([
                    'installment_count' => 'Say how many installments cover the rest of the price.',
                ]);
            }
        }
    }
}