<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The line items of a "billing" style expense claim: what an employee bought,
 * one row per thing, with the claim's amount being their sum. A claim entered
 * as one figure simply has no rows here, so both entry styles share one table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_claim_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->decimal('amount', 14, 2);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claim_items');
    }
};
