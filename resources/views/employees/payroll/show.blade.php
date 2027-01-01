<x-app-layout :pageTitle="$run->number">
    <x-slot name="header">
        <x-page-header :title="$run->number" :description="$run->period_start->format('M d Y').' – '.$run->period_end->format('M d Y').' · '.($run->preparer?->name ?: '—')" icon="document">
            <x-slot name="actions">
                @if (auth()->user()->can('employees.payroll_runs.export') && $run->payslips->isNotEmpty())
                    <x-button href="{{ route('employees.payroll.export', array_merge(['run' => $run->id], ['format' => 'csv'])) }}" variant="secondary" icon="download">CSV</x-button>
                    <x-button href="{{ route('employees.payroll.export', array_merge(['run' => $run->id], ['format' => 'json'])) }}" variant="secondary" icon="download">JSON</x-button>
                @endif
                <x-button href="{{ route('employees.payroll.index') }}" variant="ghost" icon="arrow-left">Back</x-button>
            </x-slot>
        </x-page-header>
    </x-slot>

    @include('employees._tabs')

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-4">
        <x-stat-card label="Total gross" :value="money($run->total_gross, $run->currency)" icon="money" tone="primary" />
        <x-stat-card label="Total deductions" :value="money($run->total_deductions, $run->currency)" icon="x" tone="danger" />
        <x-stat-card label="Total net" :value="money($run->total_net, $run->currency)" icon="check" tone="success" />
        <x-stat-card label="Payslips" :value="$run->payslips->count()" icon="document" tone="info" />
    </div>

    @if ($run->status !== 'void')
        <div class="mt-6 flex flex-wrap items-center gap-2">
            <x-badge :color="$run->status === 'paid' ? 'success' : ($run->status === 'void' ? 'danger' : 'warning')" dot>{{ ucfirst($run->status) }}</x-badge>
            {{-- Approve and pay are separate steps because they are separate accounting
                 events: approval recognises the wage cost and the liability owed to
                 employees, payment settles that liability against the bank. Marking a
                 draft "paid" directly would pay a liability that was never accrued. --}}
            @if (auth()->user()->can('employees.payroll_runs.approve') && $run->status === 'draft')
                <form method="POST" action="{{ route('employees.payroll.approve', $run) }}">
                    @csrf
                    <x-button type="submit" variant="primary" size="sm" icon="check"
                              onclick="return confirm('Approve this run? The wage cost is posted to the ledger.');">
                        Approve
                    </x-button>
                </form>
            @endif
            @if (auth()->user()->can('employees.payroll_runs.approve') && $run->status === 'submitted')
                <form method="POST" action="{{ route('employees.payroll.mark-paid', $run) }}">
                    @csrf
                    <x-button type="submit" variant="success" size="sm" icon="check">Mark as paid</x-button>
                </form>
            @endif
            @if (auth()->user()->can('employees.payroll_runs.approve') && $run->status === 'draft')
                <form method="POST" action="{{ route('employees.payroll.generate', $run) }}">
                    @csrf
                    <x-button type="submit" variant="secondary" size="sm" icon="zap">Regenerate payslips</x-button>
                </form>
            @endif
            @if (auth()->user()->can('employees.payroll_runs.delete') && $run->status !== 'paid')
                <form method="POST" action="{{ route('employees.payroll.destroy', $run) }}" onsubmit="return confirm('Delete this payroll run?')">
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" variant="danger-secondary" size="sm" icon="trash">Delete</x-button>
                </form>
            @endif
        </div>
    @endif

    @if ($run->notes)
        <div class="mt-6">
            <x-card title="Notes">
                <p class="text-sm text-ink-soft">{{ $run->notes }}</p>
            </x-card>
        </div>
    @endif

    @php
        // A payslip with no days present and absence equal to the whole month
        // usually means attendance was never entered, not that someone was
        // absent every working day. Worth a look before the run is approved.
        $fullyAbsent = $run->payslips->filter(
            fn ($p) => (int) $p->days_present === 0 && (float) $p->days_absent > 0,
        );
    @endphp

    @if ($fullyAbsent->isNotEmpty() && $run->status === 'draft')
        <div class="mt-6">
            <x-alert type="warning" title="No days present on some payslips">
                {{ $fullyAbsent->count() }} payslip(s) have zero days present, so every working day was treated as absence. Check the attendance records, or adjust the payslip, before approving.
            </x-alert>
        </div>
    @endif

    <div class="mt-6">
        <x-card title="Payslips" :padding="false">
            @if ($run->payslips->isEmpty())
                <p class="px-5 py-6 text-sm text-ink-faint">No payslips generated yet. Add an active salary structure and regenerate.</p>
            @else
                {{-- Desktop: full table layout. Hidden on mobile. --}}
                <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Department</th>
                                <th class="text-right">Gross</th>
                                <th class="text-right">Overtime</th>
                                <th class="text-right">Attendance deductions</th>
                                {{-- Statutory withholding is its own line. It was
                                     omitted here while net_pay already included it,
                                     so the columns did not add up to the net figure
                                     on the same row. --}}
                                <th class="text-right">Statutory</th>
                                <th class="text-right">Advance</th>
                                <th class="text-right">Net</th>
                                <th class="text-right">Payment</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($run->payslips as $payslip)
                                <tr>
                                    <td class="font-medium text-ink">{{ $payslip->employee?->fullName() ?: '—' }}</td>
                                    <td class="text-ink-soft">{{ $payslip->employee?->department?->name ?: '—' }}</td>
                                    <td class="text-right text-ink">{{ money($payslip->gross_pay, $run->currency) }}</td>
                                    <td class="text-right text-emerald-600 dark:text-emerald-400">{{ money($payslip->overtime_amount, $run->currency) }}</td>
                                    <td class="text-right text-rose-600 dark:text-rose-400">{{ money($payslip->attendance_deductions, $run->currency) }}</td>
                                    <td class="text-right text-rose-600 dark:text-rose-400">{{ money($payslip->statutory_deductions, $run->currency) }}</td>
                                    <td class="text-right text-amber-600 dark:text-amber-400">{{ money($payslip->advance_deduction, $run->currency) }}</td>
                                    <td class="text-right font-medium text-ink">{{ money($payslip->net_pay, $run->currency) }}</td>
                                    <td class="text-right font-semibold text-primary-ink">{{ money($payslip->payment_amount, $run->currency) }}</td>
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            @if (auth()->user()->can('employees.payroll_runs.approve') && $run->status !== 'paid')
                                                <a href="{{ route('employees.payroll.payslip.edit', [$run, $payslip]) }}" class="btn-ghost btn-icon btn-sm" title="Adjust">
                                                    <x-icon name="edit" class="size-4" />
                                                </a>
                                            @endif
                                            <x-button :href="route('employees.payroll.payslip', [$run, $payslip])" variant="ghost"
                                                      size="sm" icon="printer" target="_blank">Payslip</x-button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($run->payslips as $payslip)
                        <div class="p-4">
                            <p class="font-medium text-ink break-words">{{ $payslip->employee?->fullName() ?: '—' }}</p>
                            <p class="text-xs text-ink-soft break-words">{{ $payslip->employee?->department?->name ?: '—' }}</p>
                            <dl class="mt-2 grid grid-cols-2 gap-2 text-sm">
                                <div>
                                    <dt class="text-xs text-ink-faint">Gross</dt>
                                    <dd class="text-ink">{{ money($payslip->gross_pay, $run->currency) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Attendance</dt>
                                    <dd class="text-rose-600 dark:text-rose-400">{{ money($payslip->attendance_deductions, $run->currency) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Statutory</dt>
                                    <dd class="text-rose-600 dark:text-rose-400">{{ money($payslip->statutory_deductions, $run->currency) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Overtime</dt>
                                    <dd class="text-emerald-600 dark:text-emerald-400">{{ money($payslip->overtime_amount, $run->currency) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Advance</dt>
                                    <dd class="text-amber-600 dark:text-amber-400">{{ money($payslip->advance_deduction, $run->currency) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Net</dt>
                                    <dd class="font-medium text-ink">{{ money($payslip->net_pay, $run->currency) }}</dd>
                                </div>
                                <div class="col-span-2">
                                    <dt class="text-xs text-ink-faint">Payment</dt>
                                    <dd class="font-semibold text-primary-ink">{{ money($payslip->payment_amount, $run->currency) }}</dd>
                                </div>
                            </dl>
                            <div class="mt-3 flex flex-wrap items-center gap-1">
                                @if (auth()->user()->can('employees.payroll_runs.approve') && $run->status !== 'paid')
                                    <a href="{{ route('employees.payroll.payslip.edit', [$run, $payslip]) }}" class="btn-ghost btn-icon btn-sm" title="Adjust">
                                        <x-icon name="edit" class="size-4" />
                                    </a>
                                @endif
                                <x-button :href="route('employees.payroll.payslip', [$run, $payslip])" variant="ghost"
                                          size="sm" icon="printer" target="_blank">Payslip</x-button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>
    </div>
</x-app-layout>