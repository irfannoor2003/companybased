<?php

namespace Tests\Feature;

use App\Models\SalesInvoice;
use Tests\SeedsDatabase;
use Tests\TestCase;

/**
 * A sales invoice can be billed to a customer or a vendor.
 *
 * The party is stored as the real record (customer_id or supplier_id), never
 * copied into a text field, so the invoice, the PDF and the payment all point at
 * the same company. Exactly one of the two is kept, whichever the form chose.
 */
class VendorInvoicePartyTest extends TestCase
{
    use SeedsDatabase;

    private function items(): array
    {
        return [[
            'description' => 'Line',
            'qty' => '1',
            'unit_price' => '100.00',
            'discount_percent' => '0',
            'tax_percent' => '0',
        ]];
    }

    public function test_an_invoice_can_be_billed_to_a_vendor(): void
    {
        $vendor = $this->supplier('Vendor Co');

        $this->actingAs($this->userForRole('Admin'))
            ->from('/sales/invoices/create')
            ->post('/sales/invoices', [
                'party_type' => 'vendor',
                'supplier_id' => $vendor->id,
                'issue_date' => now()->toDateString(),
                'status' => 'draft',
                'items' => $this->items(),
            ])
            ->assertRedirect('/sales/invoices');

        $invoice = SalesInvoice::firstOrFail();

        $this->assertNull($invoice->customer_id);
        $this->assertSame($vendor->id, $invoice->supplier_id);
        $this->assertSame('Vendor Co', $invoice->party?->company_name);
    }

    public function test_the_chosen_party_wins_when_both_selects_submit_a_value(): void
    {
        $customer = $this->customer('Buyer Co');
        $vendor = $this->supplier('Vendor Co');

        $this->actingAs($this->userForRole('Admin'))
            ->from('/sales/invoices/create')
            ->post('/sales/invoices', [
                'party_type' => 'vendor',
                'customer_id' => $customer->id,
                'supplier_id' => $vendor->id,
                'issue_date' => now()->toDateString(),
                'status' => 'draft',
                'items' => $this->items(),
            ])
            ->assertRedirect('/sales/invoices');

        $invoice = SalesInvoice::firstOrFail();

        $this->assertNull($invoice->customer_id);
        $this->assertSame($vendor->id, $invoice->supplier_id);
    }

    public function test_a_customer_invoice_still_requires_a_customer(): void
    {
        $this->actingAs($this->userForRole('Admin'))
            ->from('/sales/invoices/create')
            ->post('/sales/invoices', [
                'issue_date' => now()->toDateString(),
                'status' => 'draft',
                'items' => $this->items(),
            ])
            ->assertSessionHasErrors('customer_id');
    }

    /**
     * The list and header show the manual number when one was given, and the
     * system number otherwise. The system number itself is never replaced.
     */
    public function test_the_displayed_number_is_the_manual_one_when_given(): void
    {
        $customer = $this->customer('Buyer Co');

        $manual = SalesInvoice::create([
            'number' => 'INV-2026-0001',
            'reference_number' => 'INV-OS-4471',
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'status' => 'draft',
        ]);

        $system = SalesInvoice::create([
            'number' => 'INV-2026-0002',
            'customer_id' => $customer->id,
            'issue_date' => now()->toDateString(),
            'status' => 'draft',
        ]);

        $this->assertSame('INV-OS-4471', $manual->displayNumber());
        $this->assertSame('INV-2026-0001', $manual->number);
        $this->assertSame('INV-2026-0002', $system->displayNumber());
    }
}
