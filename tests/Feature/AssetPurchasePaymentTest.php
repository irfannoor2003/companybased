<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\FixedAsset;
use App\Models\User;
use Tests\SeedsDatabase;
use Tests\TestCase;

/**
 * Buying an asset is real money leaving a real account. These tests pin that
 * a purchase paid from a bank or cash account posts a withdrawal, that an
 * installment plan only posts what has actually been paid, and that deleting
 * the asset unwinds its bank legs.
 */
class AssetPurchasePaymentTest extends TestCase
{
    use SeedsDatabase;

    private ?User $admin = null;

    private function admin(): User
    {
        // One admin per test: userForRole creates a user on each call.
        return $this->admin ??= $this->userForRole('Admin');
    }

    private function account(string $name, string $type = 'checking', float $opening = 100000): BankAccount
    {
        return BankAccount::create([
            'name' => $name,
            'account_number' => strtoupper(substr(md5($name), 0, 8)),
            'bank_name' => 'Test Bank',
            'currency' => 'PKR',
            'account_type' => $type,
            'opening_balance' => (string) $opening,
            'is_active' => true,
        ]);
    }

    private function createAsset(array $overrides = []): FixedAsset
    {
        $payload = array_merge([
            'name' => 'Delivery van',
            'purchase_date' => '2026-12-01',
            'purchase_cost' => '12000',
            'useful_life_months' => 60,
            'depreciation_method' => 'straight_line',
            'status' => 'in_use',
            'supplier' => 'Van Motors',
            'payment_mode' => 'none',
        ], $overrides);

        $this->actingAs($this->admin())
            ->post(route('fixed_assets.assets.store'), $payload)
            ->assertRedirect(route('fixed_assets.assets.index'));

        return FixedAsset::query()->latest('id')->firstOrFail();
    }

    public function test_paying_in_full_posts_a_withdrawal_and_lowers_the_account(): void
    {
        // A cash account: same table and same ledger as a bank account.
        $account = $this->account('Cash box', 'cash');
        $before = $account->balance();

        $asset = $this->createAsset([
            'payment_mode' => 'full',
            'bank_account_id' => $account->id,
        ]);

        $payment = $asset->payments()->firstOrFail();

        $this->assertTrue($payment->isPaid());
        $this->assertNotNull($payment->bank_transaction_id);
        $this->assertEqualsWithDelta(12000.0, (float) BankTransaction::where('reference_type', $payment->getMorphClass())->where('reference_id', $payment->id)->sum('amount'), 0.005);
        $this->assertEqualsWithDelta($before - 12000, $account->fresh()->balance(), 0.005);
    }

    public function test_installments_schedule_the_rest_and_post_only_the_down_payment(): void
    {
        $account = $this->account('Current');
        $before = $account->balance();

        $asset = $this->createAsset([
            'purchase_cost' => '12000',
            'payment_mode' => 'installment',
            'bank_account_id' => $account->id,
            'down_payment' => '2000',
            'installment_count' => 10,
            'first_due_date' => '2027-01-01',
        ]);

        // One down payment plus ten installments.
        $this->assertCount(11, $asset->payments);
        $this->assertEqualsWithDelta(2000.0, $asset->paidAmount(), 0.005);
        $this->assertEqualsWithDelta(10000.0, $asset->outstandingAmount(), 0.005);
        $this->assertEqualsWithDelta(12000.0, (float) $asset->payments()->sum('amount'), 0.005);

        // Only the down payment has left the account.
        $this->assertEqualsWithDelta($before - 2000, $account->fresh()->balance(), 0.005);

        $firstInstallment = $asset->payments()->whereNull('paid_at')->orderBy('due_date')->firstOrFail();
        $this->assertSame('2027-01-01', $firstInstallment->due_date->format('Y-m-d'));
    }

    public function test_paying_an_installment_posts_one_withdrawal_and_is_idempotent(): void
    {
        $account = $this->account('Current');

        $asset = $this->createAsset([
            'purchase_cost' => '3000',
            'payment_mode' => 'installment',
            'bank_account_id' => $account->id,
            'down_payment' => '0',
            'installment_count' => 3,
            'first_due_date' => '2027-01-01',
        ]);

        $payment = $asset->payments()->orderBy('due_date')->firstOrFail();
        $before = $account->fresh()->balance();

        $this->actingAs($this->admin())
            ->post(route('fixed_assets.assets.payments.pay', $payment))
            ->assertRedirect();

        $payment->refresh();

        $this->assertTrue($payment->isPaid());
        $this->assertNotNull($payment->bank_transaction_id);
        $this->assertEqualsWithDelta($before - 1000, $account->fresh()->balance(), 0.005);

        $posted = BankTransaction::where('reference_type', $payment->getMorphClass())->where('reference_id', $payment->id)->count();

        // Paying again changes nothing: no second withdrawal.
        $this->actingAs($this->admin())
            ->post(route('fixed_assets.assets.payments.pay', $payment))
            ->assertRedirect();

        $this->assertSame($posted, BankTransaction::where('reference_type', $payment->getMorphClass())->where('reference_id', $payment->id)->count());
    }

    public function test_deleting_the_asset_reverses_its_withdrawals(): void
    {
        $account = $this->account('Current');
        $before = $account->balance();

        $asset = $this->createAsset([
            'payment_mode' => 'full',
            'bank_account_id' => $account->id,
        ]);

        $payment = $asset->payments()->firstOrFail();
        $this->assertSame(1, BankTransaction::where('reference_type', $payment->getMorphClass())->count());

        $this->actingAs($this->admin())
            ->delete(route('fixed_assets.assets.destroy', $asset))
            ->assertRedirect(route('fixed_assets.assets.index'));

        $this->assertSame(0, BankTransaction::where('reference_type', $payment->getMorphClass())->count());
        $this->assertEqualsWithDelta($before, $account->fresh()->balance(), 0.005);
    }

    public function test_a_full_payment_needs_an_account(): void
    {
        $this->actingAs($this->admin())
            ->post(route('fixed_assets.assets.store'), [
                'name' => 'No payer',
                'purchase_cost' => '500',
                'useful_life_months' => 12,
                'depreciation_method' => 'straight_line',
                'status' => 'in_use',
                'payment_mode' => 'full',
            ])
            ->assertSessionHasErrors('bank_account_id');

        $this->assertSame(0, FixedAsset::where('name', 'No payer')->count());
    }
}
