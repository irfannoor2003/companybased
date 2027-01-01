<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Outstanding salary advance per employee pay setup. The payslip records what
 * was deducted (advance_installment) and what remains; this is the balance the
 * next payslip starts from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_structures', function (Blueprint $table) {
            $table->decimal('advance_balance', 14, 2)->default(0)->after('advance_installment');
        });
    }

    public function down(): void
    {
        Schema::table('salary_structures', function (Blueprint $table) {
            $table->dropColumn('advance_balance');
        });
    }
};
