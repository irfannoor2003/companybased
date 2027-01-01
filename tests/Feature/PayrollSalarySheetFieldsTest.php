<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\SalaryStructure;
use App\Services\PayrollService;
use Tests\SeedsDatabase;
use Tests\TestCase;

/**
 * The salary-sheet format tracks more than basic pay: day and hour rates,
 * overtime and undertime, leave, bonus and the salary advance. These tests pin
 * that each new figure is derived correctly, that overtime is opt-in, and that
 * the advance recovery never exceeds either the balance or the pay.
 */
class PayrollSalarySheetFieldsTest extends TestCase
{
    use SeedsDatabase;

    private const PERIOD_START = '2026-09-07'; // Monday

    private const PERIOD_END = '2026-09-11';   // Friday

    private function payrollRun(): PayrollRun
    {
        return PayrollRun::create([
            'number' => 'PR-'.uniqid(),
            'period_start' => self::PERIOD_START,
            'period_end' => self::PERIOD_END,
            'status' => 'draft',
            'currency' => 'PKR',
        ]);
    }

    private function employeeWithSalary(array $structure = []): Employee
    {
        $employee = Employee::create([
            'user_id' => null,
            'employee_code' => 'EMP-'.strtoupper(uniqid()),
            'first_name' => 'Sheet',
            'last_name' => 'Staff',
            'date_hired' => now()->subYear()->toDateString(),
            'employment_status' => 'active',
            'attendance_enabled' => true,
        ]);

        SalaryStructure::create(array_merge([
            'employee_id' => $employee->id,
            'basic_salary' => '25000',
            'housing_allowance' => '5000',
            'transport_allowance' => '3000',
            'other_allowance' => '0',
            'effective_from' => now()->subYear()->toDateString(),
            'is_active' => true,
        ], $structure));

        return $employee->fresh();
    }

    private function attend(Employee $employee, string $date, string $in, string $out): void
    {
        AttendanceRecord::create([
            'employee_id' => $employee->id,
            'attendance_date' => $date,
            'status' => 'present',
            'check_in_at' => $date.' '.$in,
            'check_out_at' => $date.' '.$out,
            'method' => 'manual',
        ]);
    }

    private function allWorkdays(): array
    {
        return ['2026-09-07', '2026-09-08', '2026-09-09', '2026-09-10', '2026-09-11'];
    }

    public function test_day_and_hour_rates_come_from_the_basic_salary(): void
    {
        $employee = $this->employeeWithSalary(['hours_per_day' => 8]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        // Salary-sheet basis: the structure's 30-day month, basic 25000.
        $this->assertSame(30, $payslip->working_days);
        $this->assertEqualsWithDelta(833.33, (float) $payslip->per_day_rate, 0.005);
        $this->assertEqualsWithDelta(104.1663, (float) $payslip->per_hour_rate, 0.0005);
    }

    public function test_overtime_is_not_computed_unless_the_structure_opts_in(): void
    {
        $employee = $this->employeeWithSalary();
        foreach ($this->allWorkdays() as $date) {
            // 09:00-17:30 is 8.5h, i.e. 30 minutes over an 8-hour day.
            $this->attend($employee, $date, '09:00:00', '17:30:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $this->assertEqualsWithDelta(0.0, (float) $payslip->overtime_hours, 0.0005);
        $this->assertEqualsWithDelta(0.0, (float) $payslip->overtime_amount, 0.0005);
    }

    public function test_overtime_and_undertime_are_computed_when_enabled(): void
    {
        $employee = $this->employeeWithSalary([
            'hours_per_day' => 8,
            'overtime_multiplier' => 1.5,
            'compute_overtime' => true,
        ]);

        // Two days 30 min over, one day 2 hours under.
        $this->attend($employee, '2026-09-07', '09:00:00', '17:30:00');
        $this->attend($employee, '2026-09-08', '09:00:00', '17:30:00');
        $this->attend($employee, '2026-09-09', '09:00:00', '15:00:00');

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        // 0.5 + 0.5 = 1h overtime; 2h undertime.
        $this->assertEqualsWithDelta(1.0, (float) $payslip->overtime_hours, 0.0005);
        $this->assertEqualsWithDelta(2.0, (float) $payslip->undertime_hours, 0.0005);

        // per hour = 25000 / 30 / 8 = 104.1663; overtime = 1 × 104.1663 × 1.5.
        $this->assertEqualsWithDelta(104.1663, (float) $payslip->per_hour_rate, 0.0005);
        $this->assertEqualsWithDelta(156.25, (float) $payslip->overtime_amount, 0.005);
        $this->assertEqualsWithDelta(208.33, (float) $payslip->undertime_deduction, 0.005);
    }

    public function test_approved_leave_days_inside_the_period_are_recorded(): void
    {
        $employee = $this->employeeWithSalary();

        LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type' => 'annual',
            'start_date' => '2026-09-08',
            'end_date' => '2026-09-09',
            'days' => 2,
            'reason' => 'Family event',
            'status' => 'approved',
        ]);

        // Pending leave must not count.
        LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type' => 'sick',
            'start_date' => '2026-09-10',
            'end_date' => '2026-09-10',
            'days' => 1,
            'reason' => 'Unwell',
        ]);

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $this->assertEqualsWithDelta(2.0, (float) $payslip->leave_days, 0.0005);
    }

    public function test_the_advance_is_recovered_from_the_payslip(): void
    {
        $employee = $this->employeeWithSalary([
            'advance_balance' => '10000',
            'advance_installment' => '2000',
        ]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $this->assertEqualsWithDelta(10000.0, (float) $payslip->advance_amount, 0.005);
        $this->assertEqualsWithDelta(2000.0, (float) $payslip->advance_deduction, 0.005);
        $this->assertEqualsWithDelta(8000.0, (float) $payslip->advance_remaining, 0.005);

        // Payment is net after the recovery, and the run total still uses net.
        $this->assertEqualsWithDelta(
            (float) $payslip->net_pay - 2000.0,
            (float) $payslip->payment_amount,
            0.005,
        );
    }

    public function test_the_advance_recovery_is_capped_by_the_balance(): void
    {
        $employee = $this->employeeWithSalary([
            'advance_balance' => '500',
            'advance_installment' => '2000',
        ]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $this->assertEqualsWithDelta(500.0, (float) $payslip->advance_deduction, 0.005);
        $this->assertEqualsWithDelta(0.0, (float) $payslip->advance_remaining, 0.005);
    }

    public function test_a_payslip_can_be_adjusted_and_the_run_totals_refresh(): void
    {
        $employee = $this->employeeWithSalary();
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $grossBefore = (float) $payslip->gross_pay;
        $netBefore = (float) $payslip->net_pay;

        $this->actingAs($this->userForRole('Admin'))
            ->patch(route('employees.payroll.payslip.update', [$run, $payslip]), [
                'overtime_amount' => '0',
                'undertime_deduction' => '0',
                'bonus_amount' => '1000',
                'advance_deduction' => '0',
            ])
            ->assertRedirect(route('employees.payroll.show', $run));

        $payslip->refresh();

        $this->assertEqualsWithDelta($grossBefore + 1000, (float) $payslip->gross_pay, 0.005);
        $this->assertEqualsWithDelta($netBefore + 1000, (float) $payslip->net_pay, 0.005);
        $this->assertEqualsWithDelta((float) $payslip->net_pay, (float) $run->fresh()->total_net, 0.005);
    }

    public function test_absence_days_can_be_entered_by_hand_and_are_priced_at_the_per_day_rate(): void
    {
        $employee = $this->employeeWithSalary(['working_days' => 30]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        // No absence from attendance; the clerk types 2.5 days like the sheet.
        $this->actingAs($this->userForRole('Admin'))
            ->patch(route('employees.payroll.payslip.update', [$run, $payslip]), [
                'days_absent' => '2.5',
                'advance_deduction' => '0',
            ])
            ->assertRedirect(route('employees.payroll.show', $run));

        $payslip->refresh();

        // basic 25000 / 30 = 833.33 per day, 2.5 days = 2083.33.
        $this->assertEqualsWithDelta(2.5, (float) $payslip->days_absent, 0.001);
        $this->assertEqualsWithDelta(2083.33, (float) $payslip->attendance_deductions, 0.01);
    }

    public function test_entering_overtime_hours_prices_the_amount_when_it_is_zero(): void
    {
        $employee = $this->employeeWithSalary([
            'hours_per_day' => 8,
            'overtime_multiplier' => 1.5,
        ]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);
        $grossBefore = (float) $payslip->gross_pay;

        $this->actingAs($this->userForRole('Admin'))
            ->patch(route('employees.payroll.payslip.update', [$run, $payslip]), [
                'overtime_hours' => '2',
                'overtime_amount' => '0',
                'advance_deduction' => '0',
            ])
            ->assertRedirect(route('employees.payroll.show', $run));

        $payslip->refresh();

        // per hour = 25000 / 30 / 8 = 104.1663; 2h x 1.5 = 312.50.
        $this->assertEqualsWithDelta(2.0, (float) $payslip->overtime_hours, 0.001);
        $this->assertEqualsWithDelta(312.50, (float) $payslip->overtime_amount, 0.01);
        $this->assertEqualsWithDelta($grossBefore + 312.50, (float) $payslip->gross_pay, 0.01);
    }

    public function test_an_explicit_overtime_amount_is_not_overwritten_by_hours(): void
    {
        $employee = $this->employeeWithSalary(['hours_per_day' => 8]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $this->actingAs($this->userForRole('Admin'))
            ->patch(route('employees.payroll.payslip.update', [$run, $payslip]), [
                'overtime_hours' => '2',
                'overtime_amount' => '500',
                'advance_deduction' => '0',
            ])
            ->assertRedirect(route('employees.payroll.show', $run));

        $this->assertEqualsWithDelta(500.0, (float) $payslip->fresh()->overtime_amount, 0.001);
    }

    public function test_generation_warns_when_an_employee_has_no_attendance_records(): void
    {
        $employee = $this->employeeWithSalary();
        $expected = 'No attendance records for '.$employee->fullName().' in this period - every working day was treated as absence.';

        $service = app(PayrollService::class);
        $service->generate($this->payrollRun());
        $this->assertContains($expected, $service->warnings());

        // With attendance entered, the warning goes away on the next run.
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }
        $service->generate($this->payrollRun());
        $this->assertNotContains($expected, $service->warnings());
    }

    public function test_marking_a_run_paid_reduces_the_advance_balance(): void
    {
        $employee = $this->employeeWithSalary([
            'advance_balance' => '5000',
            'advance_installment' => '2000',
        ]);
        foreach ($this->allWorkdays() as $date) {
            $this->attend($employee, $date, '09:00:00', '17:00:00');
        }

        $run = app(PayrollService::class)->generate($this->payrollRun());
        $payslip = $run->payslips->firstWhere('employee_id', $employee->id);

        $this->assertEqualsWithDelta(2000.0, (float) $payslip->advance_deduction, 0.005);

        $this->actingAs($this->userForRole('Admin'))
            ->post(route('employees.payroll.mark-paid', $run))
            ->assertRedirect();

        $this->assertEqualsWithDelta(
            3000.0,
            (float) $employee->fresh()->activeSalaryStructure()?->advance_balance,
            0.005,
        );
    }
}
