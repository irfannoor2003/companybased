<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Support\ExportsCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierController extends Controller
{
    use ExportsCsv;

    public function index(Request $request): View
    {
        $suppliers = Supplier::query()
            ->withCount(['purchaseOrders', 'purchaseInvoices'])
            ->with([
                'purchaseInvoices' => fn ($q) => $q->whereIn('status', ['sent', 'partially_paid', 'overdue'])->select('id', 'supplier_id', 'total', 'status'),
                'payments' => fn ($q) => $q->select('id', 'supplier_id', 'amount'),
                'debitNotes' => fn ($q) => $q->select('id', 'supplier_id', 'applied_amount'),
            ])
            ->when($request->filled('search'), fn ($q) => $q->search($request->search))
            ->when($request->filled('status'), fn ($q) => $q->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
                ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false)))
            ->orderBy('company_name')
            ->paginate(20)
            ->withQueryString();

        return view('suppliers.suppliers.index', compact('suppliers'));
    }

    public function create(): View
    {
        return view('suppliers.suppliers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);

        $supplier = Supplier::create([
            'company_name' => $data['company_name'],
            'short_code' => $data['short_code'] ?? null,
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'country' => $data['country'] ?? null,
            'tax_number' => $data['tax_number'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'opening_balance' => $this->signedOpeningBalance($data),
            'opening_balance_date' => $this->signedOpeningBalance($data) == 0.0
                ? null
                : ($data['opening_balance_date'] ?? null),
            'currency' => $data['currency'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'notes' => $data['notes'] ?? null,
        ]);

        return redirect()->route('suppliers.suppliers.show', $supplier)
            ->with('toasts', [['type' => 'success', 'message' => "Supplier \"{$supplier->company_name}\" created."]]);
    }

    public function show(Supplier $supplier): View
    {
        $supplier->load([
            'purchaseQuotes' => fn ($q) => $q->latest('issue_date')->limit(5),
            'purchaseOrders' => fn ($q) => $q->latest('order_date')->limit(5),
            'purchaseInvoices' => fn ($q) => $q->latest('issue_date')->limit(5),
        ]);

        return view('suppliers.suppliers.show', compact('supplier'));
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.suppliers.edit', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $this->validateData($request, $supplier->id);

        $supplier->update([
            'company_name' => $data['company_name'],
            'short_code' => $data['short_code'] ?? null,
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'mobile' => $data['mobile'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'country' => $data['country'] ?? null,
            'tax_number' => $data['tax_number'] ?? null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'opening_balance' => $this->signedOpeningBalance($data),
            'opening_balance_date' => $this->signedOpeningBalance($data) == 0.0
                ? null
                : ($data['opening_balance_date'] ?? null),
            'currency' => $data['currency'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'notes' => $data['notes'] ?? null,
        ]);

        return back()->with('toasts', [['type' => 'success', 'message' => "Supplier \"{$supplier->company_name}\" updated."]]);
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $name = $supplier->company_name;
        $supplier->delete();

        return back()->with('toasts', [['type' => 'success', 'message' => "Supplier \"{$name}\" deleted."]]);
    }

    public function export(Request $request): StreamedResponse
    {
        $suppliers = Supplier::query()
            ->withCount(['purchaseOrders', 'purchaseInvoices'])
            ->when($request->filled('search'), fn ($q) => $q->search($request->search))
            ->orderBy('company_name')
            ->get();

        return $this->streamCsv('suppliers-'.now()->format('Y-m-d').'.csv', ['ID', 'Company', 'Short code', 'Contact', 'Email', 'Phone', 'City', 'Country', 'Tax no.', 'Payment terms', 'Balance', 'Status'], $suppliers->map(fn (Supplier $s) => [
            $s->id,
            $s->company_name,
            $s->short_code,
            $s->contact_name,
            $s->email,
            $s->phone,
            $s->city,
            $s->country,
            $s->tax_number,
            $s->payment_terms,
            $s->balance(),
            $s->is_active ? 'Active' : 'Inactive',
        ]));
    }

    public function suggestShortCode(Request $request): JsonResponse
    {
        $prefix = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $request->input('name', '')), 0, 8)) ?: 'VEND';

        $existing = Supplier::query()
            ->where('short_code', 'like', $prefix.'-%')
            ->pluck('short_code');

        $max = 0;
        foreach ($existing as $code) {
            $n = (int) substr($code, strlen($prefix) + 1);
            $max = max($max, $n);
        }

        return response()->json(['code' => $prefix.'-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT)]);
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'short_code' => ['nullable', 'string', 'max:40', Rule::unique('suppliers', 'short_code')->ignore($ignoreId)],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('suppliers', 'email')->ignore($ignoreId)],
            'phone' => ['nullable', 'string', 'max:60'],
            'mobile' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:120'],
            'payment_terms' => ['nullable', 'string', 'max:120'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'opening_balance_direction' => ['nullable', 'required_with:opening_balance', Rule::in(['debit', 'credit'])],
            'opening_balance_date' => ['nullable', 'date'],
            'currency' => ['nullable', 'string', 'max:8'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'opening_balance_direction.required_with' => 'Choose whether this opening balance is owed to the supplier (+) or is a credit held for them (-).',
        ]);
    }

    /**
     * The opening balance as a signed figure.
     *
     * The form takes a magnitude plus a direction, because "the business already
     * owes the supplier this much" and "the supplier already paid us / we hold a
     * credit" are both entered as a magnitude and are distinguished only by
     * intent. Collapsing the two into one signed value at the boundary means the
     * direction can never be stored inconsistently with the amount.
     */
    private function signedOpeningBalance(array $data): float
    {
        $amount = round((float) ($data['opening_balance'] ?? 0), 2);

        if ($amount == 0.0) {
            return 0.0;
        }

        $direction = $data['opening_balance_direction'] ?? null;

        if (! filled($direction)) {
            return 0.0;
        }

        return $direction === 'credit' ? -$amount : $amount;
    }
}
