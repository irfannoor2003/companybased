<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SalesCustomer;
use App\Models\SalesInvoice;
use App\Models\SalesPayment;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Seeder;

/**
 * OPT-IN demo data for eyeballing every page on mobile and desktop.
 *
 * Deliberately NOT registered in DatabaseSeeder: it must never run on a live
 * installation or in the test suite. Run it by hand against a scratch database:
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Names include `&`, `+`, apostrophes and long text on purpose, so the
 * special-character rendering and the mobile table squeeze are both visible.
 * Idempotent: safe to run twice.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $department = Department::firstOrCreate(
            ['name' => 'Demo — Operations & Logistics'],
            ['code' => 'DEMO-OPS', 'description' => 'Sample department for UI checks', 'is_active' => true],
        );

        $customers = collect([
            ['company_name' => 'Haji Mushtaq & Sons + Co', 'contact_name' => 'Mushtaq Ahmed', 'city' => 'Lahore'],
            ['company_name' => "O'Brien & Daughters Trading", 'contact_name' => 'Pat O\'Brien', 'city' => 'Karachi'],
            ['company_name' => 'A Very Long Customer Company Name That Should Wrap Instead Of Breaking Letters', 'contact_name' => 'Long Name Person', 'city' => 'Islamabad'],
            ['company_name' => 'Gamma Traders', 'contact_name' => 'Gamma Khan', 'city' => 'Multan'],
        ])->map(fn (array $attrs) => SalesCustomer::firstOrCreate(
            ['company_name' => $attrs['company_name']],
            $attrs + [
                'email' => strtolower(preg_replace('/[^a-z]+/i', '.', $attrs['company_name'])).'@example.test',
                'currency' => 'PKR',
                'is_active' => true,
                'opening_balance' => 1500,
                'opening_balance_date' => now()->subYear()->startOfYear()->toDateString(),
            ],
        ));

        $suppliers = collect([
            ['company_name' => 'Falcon Supplies & Hardware + Co', 'contact_name' => 'Falcon Owner'],
            ['company_name' => "Raza & Brothers' Wholesale", 'contact_name' => 'Raza Sb'],
        ])->map(fn (array $attrs) => Supplier::firstOrCreate(
            ['company_name' => $attrs['company_name']],
            $attrs + ['currency' => 'PKR', 'is_active' => true, 'opening_balance' => 800],
        ));

        // Products: plain, plus one with & and + in the name.
        $productNames = ['Demo Widget', 'Demo Service & Installation + Support', 'Demo Item With A Very Long Descriptive Name That Wraps'];
        $products = collect($productNames)->values()->map(fn (string $name, int $i) => Product::firstOrCreate(
            ['name' => $name],
            [
                'slug' => 'demo-'.($i + 1),
                'sku' => 'DEMO-'.($i + 1),
                'unit' => 'pcs',
                'cost_price' => 100 * ($i + 1),
                'retail_price' => 150 * ($i + 1),
                'wholesale_price' => 130 * ($i + 1),
                'is_active' => true,
            ],
        ));

        $bank = BankAccount::firstOrCreate(
            ['name' => 'Demo Main & Savings'],
            ['bank_name' => 'Demo Bank', 'account_number' => 'DEMO-0001', 'account_type' => 'checking', 'currency' => 'PKR', 'opening_balance' => 50000, 'is_active' => true],
        );

        foreach ([[
            'customer' => $customers[0], 'amount' => 12000, 'status' => 'sent',
        ], [
            'customer' => $customers[1], 'amount' => 7500, 'status' => 'partially_paid',
        ], [
            'customer' => $customers[3], 'amount' => 3000, 'status' => 'paid',
        ]] as $i => $row) {
            $invoice = SalesInvoice::firstOrCreate(
                ['number' => 'DEMO-SI-'.($i + 1)],
                [
                    'customer_id' => $row['customer']->id,
                    'issue_date' => now()->subMonths(5 - $i)->toDateString(),
                    'due_date' => now()->addMonth()->toDateString(),
                    'status' => $row['status'],
                    'currency' => 'PKR',
                    'exchange_rate' => 1,
                    'subtotal' => $row['amount'],
                    'tax_amount' => 0,
                    'total' => $row['amount'],
                    'paid_amount' => $row['status'] === 'paid' ? $row['amount'] : 0,
                ],
            );

            if ($row['status'] !== 'sent') {
                SalesPayment::firstOrCreate(
                    ['number' => 'DEMO-SP-'.($i + 1)],
                    [
                        'invoice_id' => $invoice->id,
                        'customer_id' => $row['customer']->id,
                        'bank_account_id' => $bank->id,
                        'amount' => $row['status'] === 'paid' ? $row['amount'] : 2000,
                        'payment_date' => now()->subMonths(4 - $i)->toDateString(),
                        'method' => 'bank_transfer',
                        'currency' => 'PKR',
                        'exchange_rate' => 1,
                    ],
                );
            }
        }

        foreach ($suppliers as $i => $supplier) {
            $bill = PurchaseInvoice::firstOrCreate(
                ['number' => 'DEMO-PI-'.($i + 1)],
                [
                    'supplier_id' => $supplier->id,
                    'issue_date' => now()->subMonths(3 - $i)->toDateString(),
                    'due_date' => now()->addMonth()->toDateString(),
                    'status' => $i === 0 ? 'sent' : 'paid',
                    'currency' => 'PKR',
                    'exchange_rate' => 1,
                    'subtotal' => 5000,
                    'tax_amount' => 0,
                    'total' => 5000,
                    'paid_amount' => $i === 0 ? 0 : 5000,
                ],
            );

            if ($i > 0) {
                SupplierPayment::firstOrCreate(
                    ['number' => 'DEMO-SUP-'.($i + 1)],
                    [
                        'invoice_id' => $bill->id,
                        'supplier_id' => $supplier->id,
                        'bank_account_id' => $bank->id,
                        'amount' => 5000,
                        'payment_date' => now()->subMonths(2)->toDateString(),
                        'method' => 'bank_transfer',
                        'currency' => 'PKR',
                        'exchange_rate' => 1,
                    ],
                );
            }
        }

        foreach ([['deposit', 25000, 'Receipt from & Sons'], ['withdrawal', 4000, 'Utility bill + fee']] as $i => [$type, $amount, $desc]) {
            BankTransaction::firstOrCreate(
                ['number' => 'DEMO-BT-'.($i + 1)],
                [
                    'bank_account_id' => $bank->id,
                    'transaction_date' => now()->subMonths(2 - $i)->toDateString(),
                    'type' => $type,
                    'amount' => $amount,
                    'counterparty' => 'Demo Counterparty & Co',
                    'description' => $desc,
                    'is_reconciled' => false,
                ],
            );
        }

        Employee::firstOrCreate(
            ['employee_code' => 'DEMO-EMP-1'],
            [
                'first_name' => 'Demo',
                'last_name' => 'Employee & One',
                'email' => 'demo.employee@example.test',
                'date_hired' => now()->subYear()->toDateString(),
                'department_id' => $department->id,
                'job_title' => 'Demo Operator + Lead',
                'employment_status' => 'active',
                'attendance_enabled' => true,
            ],
        );

        $this->command?->info('Demo data seeded (customers, suppliers, products, invoices, payments, bank, employee).');
    }
}
