<x-app-layout :pageTitle="'Cash inflows'">
    <x-slot name="header">
        <x-page-header title="Cash inflows" description="Customer receipts and bank deposits recorded within the period." icon="arrow-down">
            <x-slot name="actions">
                @if (auth()->user()->can('cash_flow.inflows.export'))
                    <x-export route="cash_flow.inflows.export" />
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    @include('cash_flow._tabs')

    <x-card :padding="false" class="mt-6">
        <form method="GET" action="{{ route('cash_flow.inflows') }}" class="flex flex-wrap items-end gap-3 border-b border-line px-5 py-4">
            <div>
                <x-input name="from" label="From" type="date" value="{{ $from }}" size="sm" />
            </div>
            <div>
                <x-input name="to" label="To" type="date" value="{{ $to }}" size="sm" />
            </div>
            <div class="flex gap-2">
                <x-button type="submit" size="sm" icon="filter">Filter</x-button>
                @if (request()->hasAny(['from', 'to']))
                    <x-button href="{{ route('cash_flow.inflows') }}" variant="ghost" size="sm">Clear</x-button>
                @endif
            </div>
        </form>

        @if ($rows->isEmpty())
            <x-empty-state icon="arrow-down" title="No inflows" description="No customer receipts or bank deposits in this period." />
        @else
            {{-- Desktop: full table layout. Hidden on mobile. --}}
            <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Source</th>
                            <th>Reference</th>
                            <th>Description</th>
                            <th class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="text-ink-soft">{{ $row['date'] instanceof \DateTimeInterface ? $row['date']->format('Y-m-d') : $row['date'] }}</td>
                                <td class="text-ink">{{ $row['source'] }}</td>
                                <td><span class="font-mono text-xs text-ink-soft">{{ $row['ref'] ?? '—' }}</span></td>
                                <td class="text-ink-soft">{{ $row['desc'] ?? '—' }}</td>
                                <td class="text-right font-medium text-emerald-600 dark:text-emerald-400">+{{ money($row['amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-right font-semibold text-ink">Total</td>
                            <td class="text-right font-semibold text-emerald-600 dark:text-emerald-400">+{{ money($rows->sum('amount')) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Mobile: table hidden; separate div cards instead. --}}
            <div class="sm:hidden divide-y divide-line">
                @foreach ($rows as $row)
                    <div class="p-4">
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-ink-soft">{{ $row['date'] instanceof \DateTimeInterface ? $row['date']->format('Y-m-d') : $row['date'] }}</span>
                            <span class="text-sm text-ink">{{ $row['source'] }}</span>
                            <span class="ml-auto font-medium text-emerald-600 dark:text-emerald-400">+{{ money($row['amount']) }}</span>
                        </div>
                        <p class="mt-1 font-mono text-xs text-ink-soft">{{ $row['ref'] ?? '—' }}</p>
                        <p class="mt-0.5 text-xs text-ink-soft break-words">{{ $row['desc'] ?? '—' }}</p>
                    </div>
                @endforeach
                <div class="flex items-center justify-between px-4 py-3">
                    <span class="font-semibold text-ink">Total</span>
                    <span class="font-semibold text-emerald-600 dark:text-emerald-400">+{{ money($rows->sum('amount')) }}</span>
                </div>
            </div>
        @endif
    </x-card>
</x-app-layout>
