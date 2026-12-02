<?php

namespace Tests\Feature;

use App\Models\FiscalPeriod;
use App\Models\Module;
use App\Models\Supplier;
use App\Models\User;
use Tests\SeedsDatabase;
use Tests\TestCase;

/**
 * Adding a new business means standing up a fresh fiscal calendar for it and,
 * optionally, carrying the previous year's closing balances into it as opening
 * balances. Only balances are copied — the historical documents of the old
 * business stay where they are — which is exactly what makes a new period/year
 * receivable without a restated history.
 */
class AddBusinessTest extends TestCase
{
    use SeedsDatabase;

    private function enableAllModules(): void
    {
        Module::query()->update(['enabled' => true]);
        Module::flushCache();
    }

    public function test_an_admin_cannot_open_the_add_business_page(): void
    {
        $this->enableAllModules();

        // settings.company.manage is Super Admin only, so Admin is refused.
        $this->actingAs($this->userForRole('Admin'))
            ->get('/settings/add-business')
            ->assertForbidden();
    }

    public function test_a_super_admin_can_open_the_add_business_page(): void
    {
        $this->enableAllModules();

        $this->actingAs(User::where('email', 'superadmin@nexosdigital.test')->firstOrFail())
            ->get('/settings/add-business')
            ->assertOk();
    }

    public function test_a_non_privileged_user_cannot_open_the_add_business_page(): void
    {
        $this->enableAllModules();

        // Add Business is a structural company-level feature, gated to the
        // Super Admin (settings.company.manage). Admin does not hold it, and
        // Salesman certainly does not.
        $this->actingAs($this->userForRole('Salesman'))
            ->get('/settings/add-business')
            ->assertForbidden();
    }

    public function test_adding_a_blank_business_creates_a_fresh_open_calendar(): void
    {
        $this->enableAllModules();

        $periodsBefore = FiscalPeriod::count();

        $superAdmin = User::where('email', 'superadmin@nexosdigital.test')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post('/settings/add-business', [
                'business_name' => 'Acme Trading (2027)',
                'mode' => 'blank',
            ])
            ->assertRedirect(route('settings.add-business'));

        $this->assertSame(12, FiscalPeriod::count() - $periodsBefore);
        $this->assertSame('January 2027', FiscalPeriod::oldest('start_date')->first()->name);
    }

    public function test_a_copying_business_gets_the_previous_year_balances_as_opening_balances(): void
    {
        $this->enableAllModules();

        $periodsBefore = FiscalPeriod::count();

        $supplier = Supplier::create([
            'company_name' => 'Carry Me Supplies',
            'opening_balance' => 500,
            'opening_balance_direction' => 'debit',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $superAdmin = User::where('email', 'superadmin@nexosdigital.test')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post('/settings/add-business', [
                'business_name' => 'Acme Trading (2027)',
                'mode' => 'copy',
                'source_date' => '2026-12-31',
            ])
            ->assertRedirect(route('settings.add-business'));

        // The new business's calendar was stood up…
        $this->assertSame(12, FiscalPeriod::count() - $periodsBefore);

        // …and the old year's closing balance became the new year's opening
        // balance — balances only, no documents crossed over.
        $this->assertEqualsWithDelta(500.0, $supplier->fresh()->openingBalance(), 0.0005);
        $this->assertSame('2026-12-31', $supplier->fresh()->opening_balance_date?->toDateString());
    }

    /** @test */
    public function test_adding_a_business_starts_after_existing_periods_instead_of_overlapping(): void
    {
        $this->enableAllModules();

        // Seed a January 2027 period as if it already exists.
        FiscalPeriod::create([
            'name' => 'January 2027',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
            'status' => 'open',
        ]);

        $countBefore = FiscalPeriod::count();

        $superAdmin = User::where('email', 'superadmin@nexosdigital.test')->firstOrFail();

        $this->actingAs($superAdmin)
            ->post('/settings/add-business', [
                'business_name' => 'Acme Trading (2027)',
                'mode' => 'blank',
            ])
            ->assertRedirect(route('settings.add-business'));

        // Twelve more periods were added, starting after January 2027.
        $this->assertSame(12, FiscalPeriod::count() - $countBefore);
        $firstNew = FiscalPeriod::where('start_date', '>', '2027-01-31')->oldest('start_date')->first();
        $this->assertSame('February 2027', $firstNew->name);
        $this->assertSame('January 2028', FiscalPeriod::latest('start_date')->first()->name);
    }
}
