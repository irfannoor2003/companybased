<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The salary sheet records absence in fractions of a day (for example 10.25),
 * so the payslip's absence count must hold a decimal, not a whole number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('days_absent', 6, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->unsignedInteger('days_absent')->default(0)->change();
        });
    }
};
