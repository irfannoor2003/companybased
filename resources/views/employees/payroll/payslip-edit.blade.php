<x-app-layout :pageTitle="'Adjust payslip '.$payslip->employee?->fullName()">
    <x-slot name="header">
        <x-page-header
            :title="'Adjust payslip · '.$run->number"
            :description="$payslip->employee?->fullName().' · '.$run->period_start->format('d M Y').' – '.$run->period_end->format('d M Y')"
            icon="edit"
        >
            <x-slot name="actions">
                <x-button href="{{ route('employees.payroll.show', $run) }}" variant="ghost" icon="arrow-left">Back</x-button>
            </x-slot>
        </x-page-header>
    </x-slot>

    @include('employees._tabs')

    @php
        $currency = $run->currency;
    @endphp

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-card title="Corrections" description="The figures the salary sheet allows to be entered by hand. Blank means zero.">
                <form method="POST" action="{{ route('employees.payroll.payslip.update', [$run, $payslip]) }}" class="space-y-5">
                    @csrf
                    @method('PATCH')

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Overtime</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-input name="overtime_hours" label="Overtime hours" type="number" step="0.01" min="0" value="{{ old('overtime_hours', rtrim(rtrim(number_format((float) $payslip->overtime_hours, 2), '0'), '.')) }}" hint="Fills the amount below when it is blank." :error="$errors->first('overtime_hours')" />
                            <x-input name="overtime_amount" label="Overtime amount" type="number" step="0.01" min="0" value="{{ old('overtime_amount', $payslip->overtime_amount) }}" hint="Per hour {{ money($payslip->per_hour_rate, $currency) }} × multiplier" :error="$errors->first('overtime_amount')" />
                        </div>
                    </div>

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Undertime</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-input name="undertime_hours" label="Undertime hours" type="number" step="0.01" min="0" value="{{ old('undertime_hours', rtrim(rtrim(number_format((float) $payslip->undertime_hours, 2), '0'), '.')) }}" hint="Fills the deduction below when it is blank." :error="$errors->first('undertime_hours')" />
                            <x-input name="undertime_deduction" label="Undertime deduction" type="number" step="0.01" min="0" value="{{ old('undertime_deduction', $payslip->undertime_deduction) }}" :error="$errors->first('undertime_deduction')" />
                        </div>
                    </div>

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Absence</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-input name="days_absent" label="Absence days" type="number" step="0.01" min="0" value="{{ old('days_absent', rtrim(rtrim(number_format((float) $payslip->days_absent, 2), '0'), '.')) }}" hint="Deducted at the per-day rate ({{ money($payslip->per_day_rate, $currency) }}), like the salary sheet. Leave blank to keep the attendance count." :error="$errors->first('days_absent')" />
                        </div>
                    </div>

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Bonus</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-input name="bonus_days" label="Bonus days" type="number" step="0.01" min="0" value="{{ old('bonus_days', rtrim(rtrim(number_format((float) $payslip->bonus_days, 2), '0'), '.')) }}" :error="$errors->first('bonus_days')" />
                            <x-input name="bonus_amount" label="Bonus amount" type="number" step="0.01" min="0" value="{{ old('bonus_amount', $payslip->bonus_amount) }}" hint="Per day {{ money($payslip->per_day_rate, $currency) }}" :error="$errors->first('bonus_amount')" />
                        </div>
                    </div>

                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-soft">Salary advance</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-input name="advance_deduction" label="Deducted this payslip" type="number" step="0.01" min="0" value="{{ old('advance_deduction', $payslip->advance_deduction) }}" hint="Outstanding {{ money($payslip->advance_amount, $currency) }}; capped by balance and pay." :error="$errors->first('advance_deduction')" />
                        </div>
                    </div>

                    <div class="flex items-center gap-2 border-t border-line pt-4">
                        <x-button type="submit" icon="save">Save payslip</x-button>
                        <x-button href="{{ route('employees.payroll.show', $run) }}" variant="secondary">Cancel</x-button>
                    </div>
                </form>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Current figures">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-ink-faint">Basic</dt><dd class="text-ink">{{ money($payslip->basic_salary, $currency) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-faint">Allowances</dt><dd class="text-ink">{{ money($payslip->allowances, $currency) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-faint">Per day / hour</dt><dd class="text-ink">{{ number_format((float) $payslip->per_day_rate, 2) }} / {{ number_format((float) $payslip->per_hour_rate, 2) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-faint">Leave days</dt><dd class="text-ink">{{ rtrim(rtrim(number_format((float) $payslip->leave_days, 2), '0'), '.') }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-2"><dt class="text-ink-faint">Attendance deductions</dt><dd class="text-rose-600 dark:text-rose-400">{{ money($payslip->attendance_deductions, $currency) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-faint">Statutory</dt><dd class="text-rose-600 dark:text-rose-400">{{ money($payslip->statutory_deductions, $currency) }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-2"><dt class="font-semibold text-ink">Gross</dt><dd class="font-semibold text-ink">{{ money($payslip->gross_pay, $currency) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-faint">Net</dt><dd class="font-medium text-ink">{{ money($payslip->net_pay, $currency) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-faint">Advance remaining</dt><dd class="text-amber-600 dark:text-amber-400">{{ money($payslip->advance_remaining, $currency) }}</dd></div>
                    <div class="flex justify-between"><dt class="font-semibold text-ink">Payment</dt><dd class="font-semibold text-primary-ink">{{ money($payslip->payment_amount, $currency) }}</dd></div>
                </dl>
            </x-card>
        </div>
    </div>
</x-app-layout>
