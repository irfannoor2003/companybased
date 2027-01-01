<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a fixed asset was paid for: one row per payment (a full purchase, a
 * down payment, or each installment). A paid row is a real withdrawal from a
 * bank or cash account, so the account balance follows the purchase instead
 * of only the asset register knowing about it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_asset_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 14, 2);
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('bank_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_asset_payments');
    }
};
