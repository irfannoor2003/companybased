<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Services\Accounting\LedgerPosting;
use App\Services\AttendanceService;
use App\Services\NotificationService;
use App\Services\PayrollService;
use App\Support\ExportsCsv;
use App\Support\ExportsJson;
use App\Support\Money;
use App\Support\PayslipDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollRunController extends Controller
{
    use ExportsCsv;
    use ExportsJson;

    public function __construct(private readonly PayrollService $payroll) {}

    public function index(Request $request): View
    {
        $runs = PayrollRun::query()
            ->withCount('payslips')
            ->when($request->filled('search'), fn ($q) => $q->search($request->search))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('period_end')
            ->paginate(15)
            ->withQueryString();

        return view('employees.payroll.index', compact('runs'));
    }

    public function create(): View
    {
        return view('employees.payroll.create', [
            'employees' => Employee::query()->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'employee_code']),
        ]);
    }

    /**
     * Record the wage cost and what is owed, at the moment the run is approved.
     *
     * The posting is keyed to the run, so LedgerPosting makes it idempotent: an
     * approval that is retried or double-clicked cannot double the expense.
     */
    public function approve(PayrollRun $run): RedirectResponse
    {
        if ($run->status === 'void') {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'Void payroll runs cannot be approved.']]);
        }

        if ($run->status === 'paid') {
            return back()->with('toasts', [['type' => 'info', 'message' => 'This run is already paid.']]);
        }

        try {
            $run->update(['status' => 'submitted']);

            $entry = app(LedgerPosting::class)->payrollRunApproved(
                $run,
                $this->withheldFor($run),
                $run->period_end?->toDateString(),
            );
        } catch (\RuntimeException $e) {
            return back()->with('toasts', [['type' => 'danger', 'message' => $e->getMessage()]]);
        }

        return back()->with('toasts', [[
            'type' => 'success',
            'message' => $entry
                ? "{$run->number} approved and posted to the ledger."
                : "{$run->number} approved.",
        ]]);
    }

    /**
     * Employee tax withheld across the run's payslips.
     *
     * Summed from the payslips' own `statutory_deductions`, which the payroll
     * service computes from the employee's configured rates.
     *
     * This used to be `gross - net`. That was wrong, and wrong in a way that
     * reached the balance sheet: gross less net also contains lateness and absence,
     * which were never tax. Posting the whole difference to Payroll Tax Payable
     * made the company owe an authority money it did not owe, and left the wage
     * expense overstated because the attendance element was sitting in a tax
     * liability instead of coming back out of the cost.
     *
     * A run whose structures have no statutory rates configured now withholds
     * nothing, and says so -- an explicit zero rather than an invented liability.
     */
    private function withheldFor(PayrollRun $run): string
    {
        return Money::of($run->payslips()->sum('statutory_deductions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'currency' => ['required', 'string', 'max:8'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['integer', Rule::exists('employees', 'id')],
        ]);

        $run = PayrollRun::create([
            'number' => next_document_number('payroll_run', 'PR'),
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'status' => 'draft',
            'total_gross' => '0.00',
            'total_deductions' => '0.00',
            'total_net' => '0.00',
            'currency' => $data['currency'],
            'prepared_by' => auth()->id(),
            'notes' => $data['notes'] ?? null,
        ]);

        $employees = null;
        if (! empty($data['employee_ids'] ?? null)) {
            $employees = Employee::whereIn('id', $data['employee_ids'] ?? null)->get();
        }

        $this->payroll->generate($run, $employees);

        return redirect()->route('employees.payroll.show', $run)
            ->with('toasts', $this->generationToasts($run, "Payroll {$run->number} generated with {$run->payslips()->count()} payslips."));
    }

    /**
     * Success plus any attendance warning from the generation just run.
     *
     * @return list<array{type: string, message: string}>
     */
    private function generationToasts(PayrollRun $run, string $message): array
    {
        $toasts = [['type' => 'success', 'message' => $message]];

        if ($warnings = $this->payroll->warnings()) {
            $toasts[] = [
                'type' => 'warning',
                'message' => count($warnings).' employee(s) had no attendance records - every working day was treated as absence. Check attendance or adjust the payslips before approving.',
            ];
        }

        return $toasts;
    }

    public function show(PayrollRun $run): View
    {
        $run->load(['preparer', 'payslips.employee.department']);

        return view('employees.payroll.show', compact('run'));
    }

    /**
     * A payslip, as a PDF, for one employee in one run.
     *
     * Payslips existed only as rows in the payroll run table, which is a management
     * view: four figures, and no way to hand a document to anyone. The employee is
     * entitled to an itemised statement, and the deductions are broken out for a
     * reason -- attendance and statutory withholding are different things, and one
     * of them never belonged to the employee at all.
     *
     * The payslip is bound through its run, so a payslip id from another run cannot
     * be reached by guessing the URL.
     */
    public function payslipPdf(PayrollRun $run, Payslip $payslip): Response
    {
        abort_unless((int) $payslip->payroll_run_id === (int) $run->id, 404);

        $payslip->load(['employee.department']);
        $run->loadMissing('preparer');

        // A payslip prints through the same frame as every other document now.
        // It has no template row of its own -- an internal document the employee
        // holds, not something the customer reads -- so `payslip` borrows the
        // invoice template. Restyling invoices restyles payslips too, which is
        // the one consistent brand the print suite is meant to have.
        $html = view('documents.pdf', PayslipDocument::payload($run, $payslip))->render();

        return Pdf::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOptions(pdf_options())
            ->download('payslip-'.$run->number.'-'.($payslip->employee?->employee_code ?: $payslip->id).'.pdf');
    }

    /**
     * The per-payslip corrections the salary sheet allows by hand: overtime and
     * undertime, bonus, and how much of the advance this month recovers.
     */
    public function editPayslip(PayrollRun $run, Payslip $payslip): View
    {
        abort_unless((int) $payslip->payroll_run_id === (int) $run->id, 404);

        $payslip->load('employee');

        return view('employees.payroll.payslip-edit', compact('run', 'payslip'));
    }

    public function updatePayslip(Request $request, PayrollRun $run, Payslip $payslip): RedirectResponse
    {
        abort_unless((int) $payslip->payroll_run_id === (int) $run->id, 404);

        if ($run->status === 'paid') {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'A paid payroll run cannot be edited.']]);
        }

        $data = $request->validate([
            'overtime_hours' => ['nullable', 'numeric', 'min:0'],
            'overtime_amount' => ['nullable', 'numeric', 'min:0'],
            'undertime_hours' => ['nullable', 'numeric', 'min:0'],
            'undertime_deduction' => ['nullable', 'numeric', 'min:0'],
            'bonus_days' => ['nullable', 'numeric', 'min:0'],
            'bonus_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_deduction' => ['nullable', 'numeric', 'min:0'],
            'days_absent' => ['nullable', 'numeric', 'min:0'],
        ]);

        /*
         * Hours entered by hand price themselves when no amount is given.
         *
         * The sheet has both columns, and a clerk editing a payslip naturally
         * types "2 hours" and expects the money to follow. Before this, hours
         * were stored but never reached the gross, so the overtime amount
         * silently stayed at zero. An explicit amount still wins: hours only
         * fill it in when it is blank or zero.
         */
        $overtimeHours = (float) ($data['overtime_hours'] ?? 0);
        $overtimeAmount = (float) ($data['overtime_amount'] ?? 0);

        if ($overtimeHours > 0 && $overtimeAmount === 0.0) {
            $multiplier = (float) ($payslip->employee?->activeSalaryStructure()?->overtime_multiplier ?: 1.5094);
            $overtimeAmount = round($overtimeHours * (float) $payslip->per_hour_rate * $multiplier, 2);
        }

        $undertimeHours = (float) ($data['undertime_hours'] ?? 0);
        $undertimeDeduction = (float) ($data['undertime_deduction'] ?? 0);

        if ($undertimeHours > 0 && $undertimeDeduction === 0.0) {
            $undertimeDeduction = round($undertimeHours * (float) $payslip->per_hour_rate, 2);
        }

        $gross = round(
            (float) $payslip->basic_salary
            + (float) $payslip->allowances
            + $overtimeAmount
            - $undertimeDeduction
            + (float) ($data['bonus_amount'] ?? 0),
            2,
        );

        /*
         * Absence days are the one attendance figure the salary sheet lets a
         * clerk type by hand. When they are submitted, the attendance
         * deductions are re-priced from the payslip's own per-day rate (the
         * sheet's basis) using the configured rules, instead of keeping the
         * count that payroll generation derived from attendance records.
         */
        $daysAbsent = $payslip->days_absent;
        $attendanceDeductions = $payslip->attendance_deductions;

        if (array_key_exists('days_absent', $data) && $data['days_absent'] !== null) {
            $daysAbsent = $data['days_absent'];

            $attendance = app(AttendanceService::class);
            $rules = $attendance->rules();
            $dailyRate = (float) $payslip->per_day_rate;

            $lateDed = Money::multiply(
                $attendance->deductionFor('deduction_late_type', 'deduction_late_amount', $dailyRate, $rules),
                (string) $payslip->days_late,
            );

            $shortLeaveDed = Money::multiply(
                $attendance->deductionFor('deduction_short_leave_type', 'deduction_short_leave_amount', $dailyRate, $rules),
                (string) $payslip->days_short_leave,
            );

            $absenceUnits = Money::add((string) $daysAbsent, Money::multiply('0.5', (string) $payslip->days_half_day));

            $absentDed = Money::multiply(
                $attendance->deductionFor('deduction_absent_type', 'deduction_absent_amount', $dailyRate, $rules),
                $absenceUnits,
            );

            $attendanceDeductions = Money::add($lateDed, Money::add($shortLeaveDed, $absentDed));

            if (Money::isGreaterThan($attendanceDeductions, $gross)) {
                $attendanceDeductions = Money::of($gross);
            }
        }

        $totalDeductions = Money::add($attendanceDeductions, $payslip->statutory_deductions);

        if (Money::isGreaterThan($totalDeductions, $gross)) {
            $totalDeductions = Money::of($gross);
        }

        $net = Money::subtract($gross, $totalDeductions);
        $advanceAmount = (float) $payslip->advance_amount;

        // Never recover more than is owed, or more than the pay can cover.
        $advanceDeduction = round(max(0.0, min(
            (float) ($data['advance_deduction'] ?? 0),
            $advanceAmount,
            $net,
        )), 2);

        $payslip->update([
            'overtime_hours' => (string) ($data['overtime_hours'] ?? 0),
            'overtime_amount' => (string) $overtimeAmount,
            'undertime_hours' => (string) ($data['undertime_hours'] ?? 0),
            'undertime_deduction' => (string) $undertimeDeduction,
            'bonus_days' => (string) ($data['bonus_days'] ?? 0),
            'bonus_amount' => (string) ($data['bonus_amount'] ?? 0),
            'gross_pay' => (string) $gross,
            'days_absent' => (string) $daysAbsent,
            'attendance_deductions' => $attendanceDeductions,
            'total_deductions' => $totalDeductions,
            'advance_deduction' => (string) $advanceDeduction,
            'advance_remaining' => (string) round($advanceAmount - $advanceDeduction, 2),
            'net_pay' => $net,
            'payment_amount' => (string) round((float) $net - $advanceDeduction, 2),
        ]);

        $this->refreshRunTotals($run);

        return redirect()
            ->route('employees.payroll.show', $run)
            ->with('toasts', [['type' => 'success', 'message' => 'Payslip updated.']]);
    }

    /**
     * Re-derive the run's headline totals from its payslips after a manual edit.
     */
    private function refreshRunTotals(PayrollRun $run): void
    {
        $run->update([
            'total_gross' => (string) round((float) $run->payslips()->sum('gross_pay'), 2),
            'total_deductions' => (string) round((float) $run->payslips()->sum('total_deductions'), 2),
            'total_net' => (string) round((float) $run->payslips()->sum('net_pay'), 2),
        ]);
    }

    /**
     * Regenerate payslips (respecting the original employee scope).
     */
    public function generate(PayrollRun $run): RedirectResponse
    {
        if ($run->status === 'void') {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'Void payroll runs cannot be regenerated.']]);
        }
        try {
            $this->payroll->generate($run);
        } catch (\RuntimeException $e) {
            return back()->with('toasts', [['type' => 'danger', 'message' => $e->getMessage()]]);
        }

        return back()->with('toasts', $this->generationToasts($run, 'Payslips regenerated.'));
    }

    public function markPaid(PayrollRun $run): RedirectResponse
    {
        if ($run->status === 'void') {
            return back()->with('toasts', [['type' => 'danger', 'message' => 'Void payroll runs cannot be marked paid.']]);
        }

        $alreadyPaid = $run->status === 'paid';

        DB::transaction(function () use ($run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($run->status === 'void') {
                throw new \RuntimeException('Void payroll runs cannot be marked paid.');
            }
            if ($run->status === 'paid') {
                return;
            }

            /**
             * Settle net pay against the liability created at approval.
             *
             * LedgerPosting is idempotent on the run, so paying twice cannot debit
             * Net Pay Payable twice. If approval never posted -- a deployment with an
             * incomplete chart of accounts, or a run approved before this wiring
             * existed -- there is no liability to settle, so the approval is posted
             * here rather than leaving a payroll payout with no matching accrual.
             */
            $ledger = app(LedgerPosting::class);

            if (! $ledger->hasJournalFor($run)) {
                $ledger->payrollRunApproved($run->fresh(), null, $run->period_end?->toDateString());
            }

            $ledger->payrollPaid($run->fresh());

            // Recover the advance from each employee's pay setup, so the next
            // payslip starts from the reduced balance.
            foreach ($run->payslips()->with('employee')->get() as $payslip) {
                $deduction = (float) $payslip->advance_deduction;

                if ($deduction <= 0) {
                    continue;
                }

                $structure = $payslip->employee?->activeSalaryStructure();

                if (! $structure) {
                    continue;
                }

                $structure->update([
                    'advance_balance' => (string) max(0, round((float) $structure->advance_balance - $deduction, 2)),
                ]);
            }

            $run->update(['status' => 'paid', 'paid_at' => now()]);
        });

        if (! $alreadyPaid) {
            app(NotificationService::class)->notifyStaff(
                'employees.payroll_runs.view',
                'Payroll run paid',
                "Payroll {$run->number} for the period ending {$run->period_end->format('d M Y')} was paid out (".money($run->total_net, $run->currency).' net).',
                'success',
                route('employees.payroll.show', $run),
                auth()->id(),
            );
        }

        return back()->with('toasts', [['type' => 'success', 'message' => "{$run->number} marked as paid."]]);
    }

    public function destroy(PayrollRun $run): RedirectResponse
    {
        $run->delete();

        return redirect()->route('employees.payroll.index')
            ->with('toasts', [['type' => 'success', 'message' => "{$run->number} deleted."]]);
    }

    public function export(Request $request, PayrollRun $run): StreamedResponse
    {
        $rows = $run->payslips()->with('employee')->get()->map(fn (Payslip $p) => [
            'code' => $p->employee?->employee_code,
            'employee' => $p->employee?->fullName(),
            'basic' => $p->basic_salary,
            'allowances' => $p->allowances,
            'gross' => $p->gross_pay,
            'per_day' => $p->per_day_rate,
            'per_hour' => $p->per_hour_rate,
            'overtime_hours' => $p->overtime_hours,
            'overtime' => $p->overtime_amount,
            'undertime_hours' => $p->undertime_hours,
            'undertime' => $p->undertime_deduction,
            'leave_days' => $p->leave_days,
            'bonus' => $p->bonus_amount,
            'present' => $p->days_present,
            'late' => $p->days_late,
            'short_leave' => $p->days_short_leave,
            'half_day' => $p->days_half_day,
            'absent' => $p->days_absent,
            'deductions' => $p->total_deductions,
            'advance_deduction' => $p->advance_deduction,
            'advance_remaining' => $p->advance_remaining,
            'net' => $p->net_pay,
            'payment' => $p->payment_amount,
        ]);

        $useJson = $request->query('format') === 'json';

        return $useJson
            ? $this->streamJson($run->number.'.json', $rows)
            : $this->streamCsv($run->number.'.csv', [
                'Code', 'Employee', 'Basic', 'Allowances', 'Gross', 'Per day', 'Per hour',
                'Overtime hours', 'Overtime', 'Undertime hours', 'Undertime', 'Leave days', 'Bonus',
                'Present', 'Late', 'Short leave', 'Half day', 'Absent',
                'Deductions', 'Advance deducted', 'Advance remaining', 'Net', 'Payment',
            ], $rows->values());
    }
}
