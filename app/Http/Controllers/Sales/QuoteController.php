<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\SalesCustomer;
use App\Models\SalesOrder;
use App\Models\SalesQuote;
use App\Mail\SalesQuoteMailable;
use App\Support\DiscountLimit;
use App\Support\DocumentData;
use App\Support\DocumentItems;
use App\Support\DocumentReference;
use App\Support\ExportsCsv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteController extends Controller
{
    use DiscountLimit;
    use ExportsCsv;

    public function index(Request $request): View
    {
        $quotes = SalesQuote::query()
            ->with(['customer'])
            ->when($request->filled('search'), fn ($q) => $q->where('number', 'like', "%{$request->search}%"))
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', $request->customer))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest('issue_date')
            ->paginate(20)
            ->withQueryString();

        $customers = SalesCustomer::query()->orderBy('company_name')->get();

        return view('sales.quotes.index', compact('quotes', 'customers'));
    }

    public function create(): View
    {
        $customers = SalesCustomer::query()->orderBy('company_name')->get();
        $priceLists = PriceList::query()->orderBy('name')->get();
        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $maxDiscount = $this->getMaxDiscountForUser();

        // What the tax engine expects on this document's date.

        $taxHint = $this->taxRateHint('sales', now()->toDateString());


        return view('sales.quotes.create', compact('customers', 'priceLists', 'products', 'maxDiscount', 'taxHint'));;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reference_number' => DocumentReference::rules('sales_quotes'),
            'customer_id' => ['required', 'integer', Rule::exists('sales_customers', 'id')],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')],
            'issue_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date'],
            'status' => ['required', Rule::in(SalesQuote::statusOptions())],
            'currency' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
        ]);

        $this->validateDiscountLimits($request->input('items', []), $data['currency'] ?? null);
        $this->validateTaxRates($request->input('items', []), 'sales', $data['issue_date'] ?? null, $request->boolean('no_tax'));

        $quote = SalesQuote::create([
            'number' => next_document_number('quote', 'Q'),
            'reference_number' => DocumentReference::fromRequest($data['reference_number'] ?? null),
            'customer_id' => $data['customer_id'],
            'salesman_id' => auth()->id(),
            'price_list_id' => $data['price_list_id'] ?? null,
            'issue_date' => $data['issue_date'],
            'valid_until' => $data['valid_until'] ?? null,
            'status' => $data['status'],
            'currency' => $data['currency'] ?? null,
            'exchange_rate' => exchange_rate_for($data['currency'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        $totals = DocumentItems::sync($quote, $request->input('items', []));
        $quote->update(['subtotal' => $totals['subtotal'], 'tax_amount' => $totals['tax'], 'total' => $totals['total']]);

        return redirect()->route('sales.quotes.index')
            ->with('toasts', [['type' => 'success', 'message' => "Quote {$quote->number} created."]]);
    }

    public function edit(SalesQuote $quote): View
    {
        $quote->load(['customer', 'items.product']);
        $customers = SalesCustomer::query()->orderBy('company_name')->get();
        $priceLists = PriceList::query()->orderBy('name')->get();
        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $maxDiscount = $this->getMaxDiscountForUser();

        return view('sales.quotes.edit', compact('quote', 'customers', 'priceLists', 'products', 'maxDiscount'));
    }

    public function show(SalesQuote $quote): View
    {
        $quote->load(['customer', 'items.product']);

        return view('documents.show', DocumentData::build($quote));
    }

    public function pdf(SalesQuote $quote): Response
    {
        $this->preparePdf();
        $quote->load(['customer', 'items.product']);

        $html = view('documents.pdf', DocumentData::build($quote))->render();

        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'portrait');

        return $pdf->stream('quote-'.$quote->number.'.pdf');
    }

    public function sendEmail(Request $request, SalesQuote $quote): RedirectResponse
    {
        $quote->loadMissing(['customer', 'salesman']);

        $data = $request->validate([
            'recipient_email' => ['required', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            Mail::to($data['recipient_email'])->send(
                new SalesQuoteMailable($quote, $data['message'] ?? null)
            );

            return back()->with('toasts', [['type' => 'success', 'message' => "Quotation {$quote->number} sent to {$data['recipient_email']}."]]);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('toasts', [['type' => 'error', 'message' => 'Failed to send quotation email: '.$e->getMessage()]]);
        }
    }

    public function update(Request $request, SalesQuote $quote): RedirectResponse
    {
        if ($quote->isConverted()) {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'Converted quotes cannot be edited.']]);
        }

        $data = $request->validate([
            'reference_number' => DocumentReference::rules('sales_quotes', $quote->id),
            'customer_id' => ['required', 'integer', Rule::exists('sales_customers', 'id')],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')],
            'issue_date' => ['required', 'date'],
            'valid_until' => ['nullable', 'date'],
            'status' => ['required', Rule::in(SalesQuote::statusOptions())],
            'currency' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
        ]);

        $this->validateDiscountLimits($request->input('items', []), $data['currency'] ?? null);
        $this->validateTaxRates($request->input('items', []), 'sales', $data['issue_date'] ?? null, $request->boolean('no_tax'));

        $quote->update([
            'reference_number' => DocumentReference::fromRequest($data['reference_number'] ?? null),
            'customer_id' => $data['customer_id'],
            'price_list_id' => $data['price_list_id'] ?? null,
            'issue_date' => $data['issue_date'],
            'valid_until' => $data['valid_until'] ?? null,
            'status' => $data['status'],
            'currency' => $data['currency'] ?? null,
            'exchange_rate' => exchange_rate_for($data['currency'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        $totals = DocumentItems::sync($quote, $request->input('items', []));
        $quote->update(['subtotal' => $totals['subtotal'], 'tax_amount' => $totals['tax'], 'total' => $totals['total']]);

        return back()->with('toasts', [['type' => 'success', 'message' => "Quote {$quote->number} updated."]]);
    }

    public function destroy(SalesQuote $quote): RedirectResponse
    {
        $number = $quote->number;
        $quote->delete();

        return redirect()->route('sales.quotes.index')
            ->with('toasts', [['type' => 'success', 'message' => "Quote {$number} deleted."]]);
    }

    public function export(Request $request): StreamedResponse
    {
        $quotes = SalesQuote::query()
            ->with(['customer'])
            ->when($request->filled('search'), fn ($q) => $q->where('number', 'like', "%{$request->search}%"))
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', $request->customer))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->latest('issue_date')
            ->get();

        return $this->streamCsv('quotes-'.now()->format('Y-m-d').'.csv', ['Number', 'Customer', 'Issue date', 'Valid until', 'Status', 'Subtotal', 'Tax', 'Total'], $quotes->map(fn (SalesQuote $q) => [
            $q->number,
            $q->customer?->company_name,
            $q->issue_date?->format('Y-m-d'),
            $q->valid_until?->format('Y-m-d'),
            ucfirst($q->status),
            $q->subtotal,
            $q->tax_amount,
            $q->total,
        ]));
    }

    public function convert(SalesQuote $quote): RedirectResponse
    {
        if ($quote->isConverted()) {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'Quote already converted.']]);
        }

        // Order, its line items and the quote's back-reference must all land
        // together. Without a transaction a failure on createMany leaves an
        // order with no items while the quote still reads as unconverted, which
        // permits a second conversion.
        $order = DB::transaction(function () use ($quote) {
            $order = SalesOrder::create([
                'number' => next_document_number('order', 'SO'),
                'quote_id' => $quote->id,
                'customer_id' => $quote->customer_id,
                // Carry the quote's rep across instead of crediting the order to
                // whoever pressed Convert, so Sales-by-Salesman reporting and the
                // Sales mail identity stay attributed to the original author.
                'salesman_id' => $quote->salesman_id ?? auth()->id(),
                'issue_date' => now()->toDateString(),
                'status' => 'draft',
                'currency' => $quote->currency,
                'exchange_rate' => $quote->exchange_rate ?? exchange_rate_for($quote->currency),
                'subtotal' => $quote->subtotal,
                'discount_amount' => 0,
                'tax_amount' => $quote->tax_amount,
                'total' => $quote->total,
                'shipping_address' => $quote->customer?->address,
                'notes' => 'Converted from quote '.$quote->number,
            ]);

            $order->items()->createMany($quote->items()->get(['product_id', 'description', 'qty', 'unit_price', 'discount_percent', 'tax_percent', 'line_total'])->toArray());

            $quote->update(['converted_to_order_id' => $order->id, 'status' => 'converted']);

            return $order;
        });

        return redirect()->route('sales.orders.index')
            ->with('toasts', [['type' => 'success', 'message' => "Quote {$quote->number} converted to order {$order->number}."]]);
    }

    public function updateStatus(Request $request, SalesQuote $quote): RedirectResponse
    {
        if ($quote->isConverted()) {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'Converted quotes cannot change status.']]);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(SalesQuote::statusOptions())],
        ]);

        $quote->update(['status' => $data['status']]);

        return back()->with('toasts', [['type' => 'success', 'message' => "Quote {$quote->number} marked as {$data['status']}."]]);
    }
}
