<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Models\User;
use Tests\SeedsDatabase;
use Tests\TestCase;

/**
 * The two entry styles of an expense claim: one amount, or a billing list of
 * rows whose sum is the amount. The browser's displayed total is never trusted
 * — the server adds the rows itself.
 */
class ExpenseClaimBillingTest extends TestCase
{
    use SeedsDatabase;

    private ?User $admin = null;

    private function admin(): User
    {
        return $this->admin ??= $this->userForRole('Admin');
    }

    private function category(): ExpenseCategory
    {
        $suffix = substr(md5(uniqid('', true)), 0, 8);

        return ExpenseCategory::create([
            'name' => 'Shopping '.$suffix,
            'slug' => 'shopping-'.$suffix,
            'is_active' => true,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'entry_mode' => 'single',
            'employee_name' => 'Ahmed Saleem',
            'expense_date' => now()->toDateString(),
            'expense_category_id' => $this->category()->id,
            'merchant' => 'Metro Store',
            'amount' => '100.00',
            'currency' => 'USD',
            'notes' => null,
        ], $overrides);
    }

    private function latestClaim(): ExpenseClaim
    {
        return ExpenseClaim::query()->where('employee_name', 'Ahmed Saleem')->latest('id')->firstOrFail();
    }

    public function test_a_single_amount_claim_still_works_and_has_no_items(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload())
            ->assertRedirect();

        $claim = $this->latestClaim();

        $this->assertSame('100.00', (string) $claim->amount);
        $this->assertCount(0, $claim->items);
    }

    public function test_a_billing_claim_stores_every_row_and_sums_its_total(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'Rice 5 kg', 'amount' => '25.50'],
                    ['description' => 'Cooking oil', 'amount' => '10.25'],
                    ['description' => 'Tea pack', 'amount' => '4.25'],
                ],
            ]))
            ->assertRedirect();

        $claim = $this->latestClaim()->load('items');

        $this->assertSame(40.0, (float) $claim->amount);
        $this->assertSame(40.0, $claim->effectiveAmount());
        $this->assertSame(['Rice 5 kg', 'Cooking oil', 'Tea pack'], $claim->items->pluck('description')->all());
        $this->assertSame([0, 1, 2], $claim->items->pluck('sort_order')->all());
    }

    public function test_the_browser_total_is_not_trusted_over_the_rows(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                // A crafted request claiming a much bigger figure than its rows.
                'amount' => '9999.00',
                'items' => [
                    ['description' => 'Pencil', 'amount' => '2.00'],
                ],
            ]))
            ->assertRedirect();

        $this->assertSame(2.0, (float) $this->latestClaim()->amount);
    }

    public function test_billing_with_no_items_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [],
            ]))
            ->assertInvalid('items');

        $this->assertSame(0, ExpenseClaim::where('employee_name', 'Ahmed Saleem')->count());
    }

    public function test_an_item_without_a_description_or_price_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => '', 'amount' => '5.00'],
                    ['description' => 'Soap', 'amount' => '0'],
                ],
            ]))
            ->assertInvalid(['items.0.description', 'items.1.amount']);

        $this->assertSame(0, ExpenseClaim::where('employee_name', 'Ahmed Saleem')->count());
    }

    public function test_a_discount_applies_to_the_billing_total(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'discount_percent' => '10',
                'items' => [
                    ['description' => 'Fan', 'amount' => '300.00'],
                    ['description' => 'Bulb', 'amount' => '200.00'],
                ],
            ]))
            ->assertRedirect();

        $claim = $this->latestClaim();

        $this->assertSame(500.0, (float) $claim->amount);
        $this->assertSame(450.0, $claim->effectiveAmount());
    }

    public function test_editing_a_claim_replaces_its_rows_and_recomputes_the_total(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'Old one', 'amount' => '10.00'],
                    ['description' => 'Old two', 'amount' => '20.00'],
                ],
            ]))
            ->assertRedirect();

        $claim = $this->latestClaim();

        $this->actingAs($this->admin())
            ->put(route('accounting.expense_claims.update', $claim), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'New one', 'amount' => '7.00'],
                ],
            ]))
            ->assertRedirect();

        $claim->refresh()->load('items');

        $this->assertSame(7.0, (float) $claim->amount);
        $this->assertSame(['New one'], $claim->items->pluck('description')->all());
    }

    public function test_switching_back_to_single_amount_removes_the_rows(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'Shoes', 'amount' => '50.00'],
                ],
            ]))
            ->assertRedirect();

        $claim = $this->latestClaim();

        $this->actingAs($this->admin())
            ->put(route('accounting.expense_claims.update', $claim), $this->payload([
                'entry_mode' => 'single',
                'amount' => '75.00',
            ]))
            ->assertRedirect();

        $claim->refresh()->load('items');

        $this->assertSame(75.0, (float) $claim->amount);
        $this->assertCount(0, $claim->items);
    }

    public function test_each_billing_row_can_name_its_own_category(): void
    {
        $groceries = $this->category();
        $fuel = $this->category();

        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'Rice 5 kg', 'amount' => '25.50', 'expense_category_id' => $groceries->id],
                    ['description' => 'Petrol', 'amount' => '40.00', 'expense_category_id' => $fuel->id],
                    ['description' => 'Bag', 'amount' => '5.00', 'expense_category_id' => ''],
                ],
            ]))
            ->assertRedirect();

        $claim = $this->latestClaim()->load('items.category');

        $this->assertSame(
            [$groceries->id, $fuel->id, null],
            $claim->items->pluck('expense_category_id')->all(),
        );
        $this->assertSame($groceries->name, $claim->items->first()->category->name);
        $this->assertNull($claim->items->last()->category);
    }

    public function test_a_billing_row_category_must_exist(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'Ghost', 'amount' => '9.00', 'expense_category_id' => 999999],
                ],
            ]))
            ->assertInvalid('items.0.expense_category_id');

        $this->assertSame(0, ExpenseClaim::where('employee_name', 'Ahmed Saleem')->count());
    }

    public function test_a_single_amount_claim_accepts_the_hidden_blank_billing_rows(): void
    {
        // The form keeps its billing inputs in the page (hidden with x-show) even
        // in single mode, so they are submitted empty. They must not fail row
        // validation - which is what happened before the rules were gated on mode.
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'single',
                'amount' => '150.00',
                'items' => [
                    ['description' => '', 'amount' => '', 'expense_category_id' => ''],
                ],
            ]))
            ->assertRedirect();

        $claim = $this->latestClaim();

        $this->assertSame(150.0, (float) $claim->amount);
        $this->assertCount(0, $claim->items);
    }

    public function test_the_details_page_lists_the_billed_items(): void
    {
        $this->actingAs($this->admin())
            ->post(route('accounting.expense_claims.store'), $this->payload([
                'entry_mode' => 'billing',
                'amount' => null,
                'items' => [
                    ['description' => 'Cement bag', 'amount' => '12.00'],
                    ['description' => 'Sand 1 ton', 'amount' => '88.00'],
                ],
            ]));

        $claim = $this->latestClaim();

        $this->actingAs($this->admin())
            ->get(route('accounting.expense_claims.show', $claim))
            ->assertOk()
            ->assertSee('Billed items')
            ->assertSee('Cement bag')
            ->assertSee('Sand 1 ton');
    }
}
