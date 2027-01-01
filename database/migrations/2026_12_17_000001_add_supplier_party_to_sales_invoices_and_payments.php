<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sales invoice can now be billed to a vendor as well as a customer.
 *
 * The party stays one of two real records rather than a copy: customer_id for a
 * customer, supplier_id for a vendor. Exactly one is set, which the invoice
 * controller enforces. Payments follow the same rule, so a receipt against a
 * vendor invoice is recorded against that vendor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->change();
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('customer_id')
                ->constrained('suppliers')->nullOnDelete();
        });

        Schema::table('sales_payments', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->change();
        });

        Schema::table('sales_payments', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('customer_id')
                ->constrained('suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });

        Schema::table('sales_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
        });

        // customer_id stays nullable on the way down: a vendor invoice that
        // already exists would have no customer to fill the column with.
    }
};
