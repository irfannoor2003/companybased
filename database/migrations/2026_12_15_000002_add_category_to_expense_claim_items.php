<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A billing row can name its own expense category, like a receipt line:
 * groceries on one row, fuel on the next. Nullable so every existing row (and
 * a claim that only set the category once for the whole bill) stays valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claim_items', function (Blueprint $table) {
            $table->foreignId('expense_category_id')
                ->nullable()
                ->after('expense_claim_id')
                ->constrained('expense_categories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_claim_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_category_id');
        });
    }
};
