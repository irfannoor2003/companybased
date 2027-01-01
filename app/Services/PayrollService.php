<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryStructure;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Generates payroll runs: gross pay from the employee's active salary
 * structure, attendance-driven deductions from the configured rules, and the
 * resulting net pay per employee (payslips). Money stays in decimal strings.
 */
class PayrollService
{
    /** @var list<string> Warnings collected by the last generate() call. */
    private array $warnings = [];

    public function __construct(private readonly AttendanceService $attendance) {}

    /**
     * Warnings from the last generation, such as an employee with no
     * attendance records whose whole month was therefore treated as absence.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * (Re)generate payslips for every employee with an active salary structure
     * inside the run's period. Returns the run with totals refreshed.
     */
    public function generate(PayrollRun $run, ?Collection $employees = null): PayrollRun
    {
        return DB::transaction(function () use ($run, $employees): PayrollRun {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($run->status === 'paid') {
                throw new \RuntimeException('Paid payroll runs cannot be regenerated.');
            }

            $rules = $this->attendance->rules();
            $employees = ($employees ?? Employee::with('salaryStructures')->where('employment_status', 'active')->get())
                ->filter(fn (Employee $employee) => $employee->employment_status === 'active');

            $workDates = $this->workingDates($run->period_start, $run->period_end, $rules);
            $run->payslips()->forceDelete();
            $this->warnings = [];

            $totals = ['gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0];

            foreach ($employees as $employee) {
                $structure = $employee->activeSalaryStructure();

                if (! $structure || $structure->effective_from->gt(Carbon::parse($run->period_end))) {
                    continue;
                }

                $payslip = $this->buildPayslip($run, $employee, $structure, $workDates, $rules);

                if (! $payslip) {
                    continue;
                }

                $totals['gross'] = round($totals['gross'] + (float) $payslip->gross_pay, 2);
                $totals['deductions'] = round($totals['deductions'] + (float) $payslip->total_deductions, 2);
                $totals['net'] = round($totals['net'] + (float) $payslip->net_pay, 2);
            }

            $run->update([
                'total_gross' => (string) $totals['gross'],
                'total_deductions' => (string) $totals['deductions'],
                'total_net' => (string) $totals['net'],
            ]);

            $run->load('payslips.employee');

            return $run;
        });
    }

    public function workingDates($start, $end, array $rules): Collection
    {
        $dates = collect();
        $cursor = Carbon::parse($start)->copy();

        while ($cursor->lte(Carbon::parse($end))) {
            if ($this->attendance->isWorkingDay($cursor)) {
                $dates->push($cursor->copy());
            }
            $cursor->addDay();
        }

        return $dates;
    }

    private function buildPayslip(PayrollRun $run, Employee $employee, SalaryStructure $structure, Collection $workDates, array $rules): ?Payslip
    {
        $records = $employee->attendanceRecords()
            ->forPeriod($run->period_start->toDateString(), $run->period_end->toDateString())
            ->get()
            ->keyBy(fn (AttendanceRecord $r) => $r->attendance_date->toDateString());

        // A missing record counts as a full absence below. Say so out loud:
        // a run generated before attendance was entered would otherwise
        // silently deduct the whole month.
        if ($workDates->isNotEmpty() && $records->filter(fn (AttendanceRecord $r) => $r->check_in_at)->isEmpty()) {
            $this->warnings[] = 'No attendance records for '.$employee->fullName().' in this period - every working day was treated as absence.';
        }

        $counts = ['present' => 0, 'late' => 0, 'short_leave' => 0, 'half_day' => 0, 'absent' => 0];

        foreach ($workDates as $date) {
            $key = $date->toDateString();
            $record = $records->get($key);

            if (! $record || ! $record->check_in_at) {
                $counts['absent']++;

                continue;
            }

            $status = $record->status ?? 'present';
            if (array_key_exists($status, $counts)) {
                $counts[$status]++;
            } else {
                $counts['present']++;
            }
        }

        $gross = $structure->gross();

        /*
         * The salary-sheet basis: rates from the BASIC salary over the month's
         * working days and the length of a working day. The sheet divides by a
         * flat 30-day month, which is exactly the structure's working_days
         * field (default 30); the real working dates are only a fallback when
         * that field is empty. Snapshotted onto the payslip so a later edit to
         * the structure cannot rewrite history.
         *
         * Attendance deductions use this same per-day figure, because the
         * salary sheet prices a missed day at basic / 30 (its column M is
         * per-day rate x days). Using gross over the month's real working days
         * instead made one absence cost far more than the sheet says.
         */
        $basic = (float) $structure->basic_salary;
        $hoursPerDay = max(0.01, (float) ($structure->hours_per_day ?: 8));
        $workingDays = max(1, (int) ($structure->working_days ?: ($workDates->count() ?: 30)));
        $perDayRate = round($basic / $workingDays, 2);
        $perHourRate = round($perDayRate / $hoursPerDay, 4);
        $dailyRate = $perDayRate;

        /*
         * Overtime / undertime are opt-in per structure: a working day is not
         * defined for every company, and turning extra hours into money by
         * default would silently change every existing payslip.
         */
        $overtimeHours = 0.0;
        $undertimeHours = 0.0;

        if ($structure->compute_overtime) {
            $standardMinutes = $hoursPerDay * 60;

            foreach ($records as $record) {
                if (! $record->check_in_at || ! $record->check_out_at) {
                    continue;
                }

                $minutes = $record->work_minutes !== null
                    ? (float) $record->work_minutes
                    : (float) $record->check_in_at->diffInMinutes($record->check_out_at);

                $difference = $minutes - $standardMinutes;

                if ($difference > 0) {
                    $overtimeHours += $difference / 60;
                } elseif ($difference < 0) {
                    $undertimeHours += abs($difference) / 60;
                }
            }
        }

        $overtimeMultiplier = (float) ($structure->overtime_multiplier ?: 1.5094);
        $overtimeAmount = round($overtimeHours * $perHourRate * $overtimeMultiplier, 2);
        $undertimeDeduction = round($undertimeHours * $perHourRate, 2);

        // Approved leave days that fall on working dates inside this period.
        // Recorded for the slip; the money is already handled by the absence
        // rules above, so it is not deducted a second time.
        $approvedLeave = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $run->period_end)
            ->whereDate('end_date', '>=', $run->period_start)
            ->get();

        $leaveDays = (float) $workDates->filter(
            fn (Carbon $date) => $approvedLeave->contains(
                fn (LeaveRequest $leave) => $date->copy()->betweenIncluded(
                    $leave->start_date->copy()->startOfDay(),
                    $leave->end_date->copy()->endOfDay(),
                ),
            ),
        )->count();

        // Bonus is recorded per slip; there is no automatic source for it yet.
        $bonusDays = 0.0;
        $bonusAmount = round($bonusDays * $perDayRate, 2);

        // Extras fold into gross, so gross - deductions = net stays true.
        $grossWithExtras = round($gross + $overtimeAmount - $undertimeDeduction + $bonusAmount, 2);

        // Each deduction is a money amount scaled by a headcount, and each product
        // is rounded to the scale before the three are added. Multiplying in float
        // and rounding only the sum leaves a fraction of a rupee in the payslip
        // (12.999999999 vs 13.00) that does not survive a re-read of the column.
        $lateDed = Money::multiply(
            $this->attendance->deductionFor('deduction_late_type', 'deduction_late_amount', $dailyRate, $rules),
            $counts['late'],
        );

        $shortLeaveDed = Money::multiply(
            $this->attendance->deductionFor('deduction_short_leave_type', 'deduction_short_leave_amount', $dailyRate, $rules),
            $counts['short_leave'],
        );

        $absentPerDay = $this->attendance->deductionFor('deduction_absent_type', 'deduction_absent_amount', $dailyRate, $rules);

        // A half day counts as half an absence, hence the 0.5 factor.
        $absenceUnits = Money::add($counts['absent'], Money::multiply('0.5', $counts['half_day']));
        $absentDed = Money::multiply($absentPerDay, $absenceUnits);

        $attendanceDeductions = Money::add($lateDed, $shortLeaveDed, $absentDed);

        /**
         * Deductions are capped at gross pay.
         *
         * The daily rate is gross divided by the number of working days, so a full
         * month of absence multiplies back to very nearly the whole salary -- and
         * because each product is rounded to the money scale before being summed,
         * it can land a fraction above gross. The payslip then shows a *negative*
         * net pay, which is not a thing: nobody owes the company their salary.
         *
         * Clamping here rather than at the posting layer keeps the payslip itself
         * honest, because it is the document a payroll clerk reconciles against.
         */
        if (Money::isGreaterThan($attendanceDeductions, $gross)) {
            $attendanceDeductions = Money::of($gross);
        }

        /**
         * Statutory withholding, computed from the employee's own rates.
         *
         * Deliberately separate from attendance above. The two are different kinds
         * of money: attendance is a smaller wage earned, which comes back out of
         * the expense; statutory withholding is money held on behalf of an
         * authority, which is a liability and never touches the P&L at all.
         *
         * Both rates default to zero, so a structure that has not been configured
         * produces a payslip with no withholding rather than a fabricated one.
         */
        $statutoryDeductions = Money::add(
            Money::percentageOf($gross, (string) ($structure->statutory_tax_percent ?? 0)),
            Money::percentageOf($gross, (string) ($structure->statutory_social_percent ?? 0)),
        );

        $totalDeductions = Money::add($attendanceDeductions, $statutoryDeductions);

        // The cap is applied to the combined total: whatever the reason, an employee
        // does not pay back more than they earn.
        if (Money::isGreaterThan($totalDeductions, $gross)) {
            $totalDeductions = Money::of($gross);
        }

        $net = Money::subtract($grossWithExtras, $totalDeductions);

        /*
         * Salary advance: the outstanding balance, what this slip takes back
         * (the agreed instalment, never more than is owed or than the pay can
         * cover), and what remains. The payment figure is what the employee is
         * actually handed after that recovery.
         */
        $advanceAmount = round((float) $structure->advance_balance, 2);
        $advanceDeduction = round(max(0.0, min(
            (float) $structure->advance_installment,
            $advanceAmount,
            (float) $net,
        )), 2);
        $advanceRemaining = round($advanceAmount - $advanceDeduction, 2);
        $paymentAmount = Money::subtract($net, $advanceDeduction);

        return $run->payslips()->create([
            'employee_id' => $employee->id,
            'basic_salary' => (string) $structure->basic_salary,
            'allowances' => (string) $structure->allowances(),
            'gross_pay' => Money::of($grossWithExtras),
            'working_days' => $workingDays,
            'hours_per_day' => (string) $hoursPerDay,
            'per_day_rate' => (string) $perDayRate,
            'per_hour_rate' => (string) $perHourRate,
            'overtime_hours' => (string) round($overtimeHours, 2),
            'overtime_amount' => (string) $overtimeAmount,
            'undertime_hours' => (string) round($undertimeHours, 2),
            'undertime_deduction' => (string) $undertimeDeduction,
            'leave_days' => (string) $leaveDays,
            'bonus_days' => (string) $bonusDays,
            'bonus_amount' => (string) $bonusAmount,
            'advance_amount' => (string) $advanceAmount,
            'advance_deduction' => (string) $advanceDeduction,
            'advance_remaining' => (string) $advanceRemaining,
            'days_present' => $counts['present'],
            'days_late' => $counts['late'],
            'days_short_leave' => $counts['short_leave'],
            'days_half_day' => $counts['half_day'],
            'days_absent' => $counts['absent'],
            'attendance_deductions' => $attendanceDeductions,
            'statutory_deductions' => $statutoryDeductions,
            'total_deductions' => $totalDeductions,
            'net_pay' => $net,
            'payment_amount' => $paymentAmount,
        ]);
    }
}
