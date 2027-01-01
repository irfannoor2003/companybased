<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The columns the company's salary-sheet format tracks beyond the original
 * payslip: the day/hour rates it derives every other figure from, overtime and
 * undertime, leave, bonus, and the salary advance.
 *
 * Every column has a default so existing payslips stay valid, and the
 * calculations that fill them are additive: a structure that has not opted
 * into overtime produces exactly the payslip it produced before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            // Basis of the rates, snapshotted so a historical payslip never
            // changes when the structure's working days are edited later.
            $table->unsignedSmallInteger('working_days')->default(30)->after('gross_pay');
            $table->decimal('hours_per_day', 5, 2)->default(8)->after('working_days');
            $table->decimal('per_day_rate', 14, 2)->default(0)->after('hours_per_day');
            $table->decimal('per_hour_rate', 14, 4)->default(0)->after('per_day_rate');

            // Hours above/below a standard day, and what they are worth.
            $table->decimal('overtime_hours', 8, 2)->default(0)->after('per_hour_rate');
            $table->decimal('overtime_amount', 14, 2)->default(0)->after('overtime_hours');
            $table->decimal('undertime_hours', 8, 2)->default(0)->after('overtime_amount');
            $table->decimal('undertime_deduction', 14, 2)->default(0)->after('undertime_hours');

            // Approved leave days inside the period, and the bonus.
            $table->decimal('leave_days', 8, 2)->default(0)->after('undertime_deduction');
            $table->decimal('bonus_days', 8, 2)->default(0)->after('leave_days');
            $table->decimal('bonus_amount', 14, 2)->default(0)->after('bonus_days');

            // Salary advance: what was outstanding, what this payslip takes
            // back, and what remains.
            $table->decimal('advance_amount', 14, 2)->default(0)->after('bonus_amount');
            $table->decimal('advance_deduction', 14, 2)->default(0)->after('advance_amount');
            $table->decimal('advance_remaining', 14, 2)->default(0)->after('advance_deduction');

            // Net after the advance deduction -- the figure actually handed over.
            $table->decimal('payment_amount', 14, 2)->default(0)->after('net_pay');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn([
                'working_days', 'hours_per_day', 'per_day_rate', 'per_hour_rate',
                'overtime_hours', 'overtime_amount', 'undertime_hours', 'undertime_deduction',
                'leave_days', 'bonus_days', 'bonus_amount',
                'advance_amount', 'advance_deduction', 'advance_remaining', 'payment_amount',
            ]);
        });
    }
};
