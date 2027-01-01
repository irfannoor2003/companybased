<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The salary-sheet format's inputs that belong to the employee's pay setup:
 * how many days the month is paid over, how long a working day is, the overtime
 * premium, and the agreed monthly advance instalment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_structures', function (Blueprint $table) {
            $table->unsignedSmallInteger('working_days')->default(30)->after('other_allowance');
            $table->decimal('hours_per_day', 5, 2)->default(8)->after('working_days');
            $table->decimal('overtime_multiplier', 5, 2)->default(1.5)->after('hours_per_day');
            $table->boolean('compute_overtime')->default(false)->after('overtime_multiplier');
            $table->decimal('advance_installment', 14, 2)->default(0)->after('compute_overtime');
        });
    }

    public function down(): void
    {
        Schema::table('salary_structures', function (Blueprint $table) {
            $table->dropColumn([
                'working_days', 'hours_per_day', 'overtime_multiplier',
                'compute_overtime', 'advance_installment',
            ]);
        });
    }
};
