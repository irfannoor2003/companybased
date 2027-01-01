<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payslip extends Model
{
    use Auditable;
    use SoftDeletes;

    protected $auditModule = 'employees';

    protected $fillable = [
        'payroll_run_id', 'employee_id', 'basic_salary', 'allowances', 'gross_pay',
        'working_days', 'hours_per_day', 'per_day_rate', 'per_hour_rate',
        'overtime_hours', 'overtime_amount', 'undertime_hours', 'undertime_deduction',
        'leave_days', 'bonus_days', 'bonus_amount',
        'advance_amount', 'advance_deduction', 'advance_remaining',
        'days_present', 'days_late', 'days_short_leave', 'days_half_day', 'days_absent',
        'attendance_deductions', 'statutory_deductions', 'total_deductions', 'net_pay',
        'payment_amount', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'decimal:2',
            'allowances' => 'decimal:2',
            'gross_pay' => 'decimal:2',
            'hours_per_day' => 'decimal:2',
            'per_day_rate' => 'decimal:2',
            'per_hour_rate' => 'decimal:4',
            'overtime_hours' => 'decimal:2',
            'overtime_amount' => 'decimal:2',
            'undertime_hours' => 'decimal:2',
            'undertime_deduction' => 'decimal:2',
            'leave_days' => 'decimal:2',
            'bonus_days' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'advance_amount' => 'decimal:2',
            'advance_deduction' => 'decimal:2',
            'advance_remaining' => 'decimal:2',
            'attendance_deductions' => 'decimal:2',
            'statutory_deductions' => 'decimal:2',
            'total_deductions' => 'decimal:2',
            'net_pay' => 'decimal:2',
            'payment_amount' => 'decimal:2',
            'days_absent' => 'decimal:2',
        ];
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
