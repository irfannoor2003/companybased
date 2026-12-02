<?php

namespace Tests\Feature;

use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use Tests\SeedsDatabase;
use Tests\TestCase;

/**
 * A supplier that migrated from a spreadsheet / an earlier system already owes the
 * business an amount (AP) before their first purchase document in this system. There
 * was nowhere to record it, so every payable balance, ledger and statement started
 * from zero and was wrong by that opening amount — silently, because the arithmetic
 * was internally consistent.
 *
 * The amount is entered as a magnitude plus a direction, and collapsed to one
 * signed value at the boundary so the sign can never be stored inconsistently
 * with the amount. This is the purchasing half of the year-end carry-forward: when
 * a new business / fiscal year starts, the closing balances of the old one become
 * opening balances here, without the historical entries having to move.
 */
class SupplierOpeningBalanceTest extends TestCase
{
    use SeedsDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Acme Supplies',
            'is_active' => 1,
        ], $overrides);
    }

    public function test_a_debit_opening_balance_increases_what_the_supplier_owes(): void
    {
        $this->actingAs($this->userForRole('Admin'))
            ->post('/suppliers', $this->payload([
                'opening_balance' => '500',
                'opening_balance_direction' => 'debit',
            ]))
            ->assertSessionHasNoErrors();

        $supplier = Supplier::where('company_name', 'Acme Supplies')->firstOrFail();

        $this->assertEqualsWithDelta(500.0, $supplier->openingBalance(), 0.0005, 'debit is stored positive');
        $this->assertEqualsWithDelta(500.0, $supplier->balance(), 0.0005);
    }

    public function test_a_credit_opening_balance_reduces_what_the_supplier_owes(): void
    {
        $this->actingAs($this->userForRole('Admin'))
            ->post('/suppliers', $this->payload([
                'opening_balance' => '300',
                'opening_balance_direction' => 'credit',
            ]))
            ->assertSessionHasNoErrors();

        $supplier = Supplier::where('company_name', 'Acme Supplies')->firstOrFail();

        $this->assertEqualsWithDelta(-300.0, $supplier->openingBalance(), 0.0005, 'credit is stored negative');
        $this->assertEqualsWithDelta(-300.0, $supplier->balance(), 0.0005);
    }

    public function test_no_opening_balance_defaults_to_zero(): void
    {
        $this->actingAs($this->userForRole('Admin'))
            ->post('/suppliers', $this->payload())
            ->assertSessionHasNoErrors();

        $supplier = Supplier::where('company_name', 'Acme Supplies')->firstOrFail();

        $this->assertEqualsWithDelta(0.0, $supplier->openingBalance(), 0.0005);
        $this->assertEqualsWithDelta(0.0, $supplier->balance(), 0.0005);
    }

    public function test_an_amount_with_no_direction_is_refused(): void
    {
        // Storing a positive amount with no stated intent is the case that used
        // to silently mean one of two opposite things.
        $this->actingAs($this->userForRole('Admin'))
            ->post('/suppliers', $this->payload(['opening_balance' => '500']))
            ->assertSessionHasErrors('opening_balance_direction');

        $this->assertSame(0, Supplier::where('company_name', 'Acme Supplies')->count());
    }

    public function test_a_negative_amount_is_refused(): void
    {
        // The sign is expressed by the direction, not by typing a minus. A
        // negative number here is a data-entry error, not a credit.
        $this->actingAs($this->userForRole('Admin'))
            ->post('/suppliers', $this->payload([
                'opening_balance' => '-500',
                'opening_balance_direction' => 'debit',
            ]))
            ->assertSessionHasErrors('opening_balance');

        $this->assertSame(0, Supplier::where('company_name', 'Acme Supplies')->count());
    }

    public function test_editing_a_supplier_can_change_the_opening_balance(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Edit Supplies',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($this->userForRole('Admin'))
            ->put("/suppliers/{$supplier->id}", [
                'company_name' => 'Edit Supplies',
                'opening_balance' => '250',
                'opening_balance_direction' => 'debit',
            ])
            ->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(250.0, $supplier->fresh()->openingBalance(), 0.0005);
    }

    public function test_zeroing_the_opening_balance_clears_the_date(): void
    {
        // A date left behind on a zero balance would date the carried-forward
        // row to a period it no longer applies to.
        $supplier = Supplier::create([
            'company_name' => 'Zero Supplies',
            'opening_balance' => 100,
            'opening_balance_date' => '2026-01-01',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($this->userForRole('Admin'))
            ->put("/suppliers/{$supplier->id}", [
                'company_name' => 'Zero Supplies',
                'opening_balance' => '0',
                'opening_balance_direction' => 'debit',
                'opening_balance_date' => '2026-01-01',
            ])
            ->assertSessionHasNoErrors();

        $fresh = $supplier->fresh();

        $this->assertEqualsWithDelta(0.0, $fresh->openingBalance(), 0.0005);
        $this->assertNull($fresh->opening_balance_date);
    }

    public function test_the_create_form_explains_the_opening_balance(): void
    {
        $this->actingAs($this->userForRole('Admin'))
            ->get('/suppliers/create')
            ->assertOk()
            ->assertSee('opening_balance')
            ->assertSee('+ Owed')
            ->assertSee('In credit');
    }

    public function test_the_edit_form_round_trips_a_credit_opening_balance(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Round Supplies',
            'opening_balance' => -450,
            'opening_balance_date' => '2026-02-01',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $html = $this->actingAs($this->userForRole('Admin'))
            ->get("/suppliers/{$supplier->id}/edit")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('450', $html, 'the magnitude is shown without its sign');
        $this->assertStringContainsString('2026-02-01', $html);
    }

    public function test_the_supplier_ledger_lists_the_opening_balance(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Ledger Supplies',
            'opening_balance' => '500',
            'opening_balance_date' => '2026-01-01',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $html = $this->actingAs($this->userForRole('Admin'))
            ->get(route('suppliers.supplier_ledger.show', $supplier))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Opening balance', $html, 'the opening figure must be its own ledger line');
        $this->assertStringContainsString('Brought forward', $html);
        $this->assertStringContainsString('500', $html);
    }

    public function test_the_supplier_ledger_export_carries_the_opening_balance(): void
    {
        $supplier = Supplier::create([
            'company_name' => 'Ledger Supplies Export',
            'opening_balance' => '500',
            'opening_balance_date' => '2026-01-01',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $bill = PurchaseInvoice::create([
            'number' => 'PIN-EXP-'.uniqid(),
            'supplier_id' => $supplier->id,
            'issue_date' => now()->toDateString(),
            'status' => 'sent',
            'currency' => 'USD',
            'exchange_rate' => 1,
            'subtotal' => 200,
            'tax_amount' => 0,
            'total' => 200,
            'paid_amount' => 0,
        ]);

        $csv = $this->actingAs($this->userForRole('Admin'))
            ->get(route('suppliers.supplier_ledger.export', $supplier))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Opening balance', $csv);
        $this->assertStringContainsString('Brought forward', $csv);
        $this->assertLessThan(
            strpos($csv, 'Invoice'),
            strpos($csv, 'Opening balance'),
            'the CSV must order the opening row first, matching the screen',
        );
    }
}
