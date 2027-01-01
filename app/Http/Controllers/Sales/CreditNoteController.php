<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SalesCreditNote;
use App\Models\SalesCustomer;
use App\Models\SalesInvoice;
use App\Support\CreditNoteApplication;
use App\Support\DiscountLimit;
use App\Support\DocumentData;
use App\Support\DocumentItems;
use App\Support\DocumentReference;
use App\Support\ExportsCsv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CreditNoteController extends Controller
{
    use DiscountLimit;
    use ExportsCsv;

    public function index(Request $request): View
    {
        $creditNotes = SalesCreditNote::query()
            ->with(['customer'])
            ->when($request->filled('search'), fn ($q) => $q->where('number', 'like', "%{$request->search}%"))
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', $request->customer))
            ->latest('issue_date')
            ->paginate(20)
            ->withQueryString();

        $customers = SalesCustomer::query()->orderBy('company_name')->get();

        return view('sales.credit_notes.index', compact('creditNotes', 'customers'));
    }

    public function create(Request $request): View
    {
        $customers = SalesCustomer::query()->orderBy('company_name')->get();
        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $maxDiscount = $this->getMaxDiscountForUser();

        $fromInvoice = null;
        if ($request->filled('invoice')) {
            $fromInvoice = SalesInvoice::query()->with(['items.product'])->findOrFail($request->invoice);
        }

        // What the tax engine expects on this document's date.

        $taxHint = $this->taxRateHint('sales', now()->toDateString());


        return view('sales.credit_notes.create', compact('customers', 'products', 'fromInvoice', 'maxDiscount', 'taxHint'));;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateData($request);
        $this->validateDiscountLimits($request->input('items', []), $data['currency'] ?? null);
        $this->validateTaxRates($request->input('items', []), 'sales', $data['issue_date'] ?? null, $request->boolean('no_tax'));

        $note = SalesCreditNote::create([
            'number' => next_document_number('credit_note', 'CN'),
            'reference_number' => DocumentReference::fromRequest($data['reference_number'] ?? null),
            'invoice_id' => $data['invoice_id'] ?? null,
            'customer_id' => $data['customer_id'],
            'issue_date' => $data['issue_date'],
            'reason' => $data['reason'] ?? null,
            'currency' => $data['currency'] ?? null,
            'exchange_rate' => exchange_rate_for($data['currency'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        $totals = DocumentItems::sync($note, $request->input('items', []));
        $note->update(['subtotal' => $totals['subtotal'], 'tax_amount' => $totals['tax'], 'total' => $totals['total']]);

        $applied = CreditNoteApplication::sync($note->fresh());

        // Reverse the revenue, the output tax and the receivable in the general
        // ledger. Without this the credit note settled on the customer's balance
        // but left the original sale standing in the books, so one credit note was
        // enough to make the balance sheet disagree with the sales register.
        app(\App\Services\Accounting\LedgerPosting::class)->creditNoteIssued($note->fresh());

        $message = "Credit note {$note->number} created.";

        if ($applied > 0.0) {
            $message .= ' '.money($applied, $note->currency).' was deducted from the customer balance.';
        }

        return redirect()->route('sales.credit_notes.index')
            ->with('toasts', [['type' => 'success', 'message' => $message]]);
    }

    public function edit(SalesCreditNote $creditNote): View
    {
        $creditNote->load(['customer', 'items.product', 'invoice']);
        $customers = SalesCustomer::query()->orderBy('company_name')->get();
        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $maxDiscount = $this->getMaxDiscountForUser();

        return view('sales.credit_notes.edit', compact('creditNote', 'customers', 'products', 'maxDiscount'));
    }

    public function show(SalesCreditNote $creditNote): View
    {
        $creditNote->load(['customer', 'items.product', 'invoice']);

        return view('documents.show', DocumentData::build($creditNote));
    }

    public function pdf(SalesCreditNote $creditNote): Response
    {
        $creditNote->load(['customer', 'items.product', 'invoice']);

        $html = view('documents.pdf', DocumentData::build($creditNote))->render();

        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'portrait');

        return $pdf->stream('credit-note-'.$creditNote->number.'.pdf');
    }

    public function update(Request $request, SalesCreditNote $creditNote): RedirectResponse
    {
        $data = $this->validateData($request, $creditNote->id);
        $this->validateDiscountLimits($request->input('items', []), $data['currency'] ?? null);
        $this->validateTaxRates($request->input('items', []), 'sales', $data['issue_date'] ?? null, $request->boolean('no_tax'));

        $previousInvoiceId = $creditNote->invoice_id;

        $creditNote->update([
            'reference_number' => DocumentReference::fromRequest($data['reference_number'] ?? null),
            'invoice_id' => $data['invoice_id'] ?? null,
            'customer_id' => $data['customer_id'],
            'issue_date' => $data['issue_date'],
            'reason' => $data['reason'] ?? null,
            'currency' => $data['currency'] ?? null,
            'exchange_rate' => exchange_rate_for($data['currency'] ?? null),
            'notes' => $data['notes'] ?? null,
        ]);

        $totals = DocumentItems::sync($creditNote, $request->input('items', []));
        $creditNote->update(['subtotal' => $totals['subtotal'], 'tax_amount' => $totals['tax'], 'total' => $totals['total']]);

        CreditNoteApplication::sync($creditNote->fresh());

        // Re-post rather than post again. The original journal carries the figures
        // as first issued, so an amended note would otherwise leave the ledger
        // showing the superseded amounts while the document shows the new ones.
        app(\App\Services\Accounting\LedgerPosting::class)->repost(
            $creditNote->fresh(),
            fn ($ledger) => $ledger->creditNoteIssued($creditNote->fresh()),
        );

        // Re-pointing a note leaves its old invoice carrying credit that is no
        // longer applied to it, which would leave that bill reading as settled
        // by a note that no longer refers to it.
        if ($previousInvoiceId && (int) $previousInvoiceId !== (int) $creditNote->invoice_id) {
            CreditNoteApplication::resyncInvoice(SalesInvoice::query()->findOrFail($previousInvoiceId));
        }

        return back()->with('toasts', [['type' => 'success', 'message' => "Credit note {$creditNote->number} updated."]]);
    }

    public function destroy(SalesCreditNote $creditNote): RedirectResponse
    {
        $number = $creditNote->number;
        $invoiceId = $creditNote->invoice_id;

        // Void the journal before the row goes, or the ledger keeps revenue and
        // output tax recognised for a document that no longer exists. Voiding
        // rather than deleting is what leaves the reversal on the audit trail.
        $posting = app(\App\Services\Accounting\LedgerPosting::class);

        if ($posting->hasJournalFor($creditNote)) {
            $posting->reverse($creditNote, 'Credit note deleted');
        }

        $creditNote->delete();

        // The invoice it credited has to stop counting it, or the customer keeps
        // a reduction for a note that no longer exists.
        if ($invoiceId) {
            CreditNoteApplication::resyncInvoice(SalesInvoice::query()->find($invoiceId));
        }

        return redirect()->route('sales.credit_notes.index')
            ->with('toasts', [['type' => 'success', 'message' => "Credit note {$number} deleted."]]);
    }

    public function export(Request $request): StreamedResponse
    {
        $creditNotes = SalesCreditNote::query()
            ->with(['customer'])
            ->when($request->filled('search'), fn ($q) => $q->where('number', 'like', "%{$request->search}%"))
            ->when($request->filled('customer'), fn ($q) => $q->where('customer_id', $request->customer))
            ->latest('issue_date')
            ->get();

        return $this->streamCsv('credit-notes-'.now()->format('Y-m-d').'.csv', ['Number', 'Customer', 'Invoice', 'Issue date', 'Reason', 'Subtotal', 'Tax', 'Total', 'Applied'], $creditNotes->map(fn (SalesCreditNote $n) => [
            $n->number,
            $n->customer?->company_name,
            $n->invoice?->number ?? '—',
            $n->issue_date?->format('Y-m-d'),
            $n->reason,
            $n->subtotal,
            $n->tax_amount,
            $n->total,
            $n->applied_amount,
        ]));
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'reference_number' => DocumentReference::rules('sales_credit_notes', $ignoreId),
            'invoice_id' => ['nullable', 'integer', Rule::exists('sales_invoices', 'id')],
            'customer_id' => ['required', 'integer', Rule::exists('sales_customers', 'id')],
            'issue_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1'],
        ]);
    }
}
