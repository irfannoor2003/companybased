<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier that migrated from a spreadsheet or another system already owes the
 * business an amount (AP) before their first purchase invoice in this system.
 * Without somewhere to record it the payable balance started from zero and every
 * statement, ledger and balance-sheet figure was wrong by that opening amount —
 * silently, because the arithmetic was internally consistent.
 *
 * Stored signed: a positive value means the business owed the supplier that much
 * on day one, a negative value means the supplier was in credit with the business
 * (an advance or an overpayment still held). A single signed column avoids the
 * ambiguity of a separate amount + direction pair that can be persisted
 * inconsistently.
 *
 * This is the purchasing half of the year-end carry-forward: when a new business
 * / fiscal year starts, the closing balances of the old one become opening
 * balances here, without the historical entries having to move.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->decimal('opening_balance', 14, 2)->default(0)->after('is_active');
            $table->date('opening_balance_date')->nullable()->after('opening_balance');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['opening_balance', 'opening_balance_date']);
        });
    }
};
