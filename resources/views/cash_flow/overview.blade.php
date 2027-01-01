<x-app-layout :pageTitle="'Cash flow overview'">
    <x-slot name="header">
        <x-page-header title="Cash flow" description="Position, movements and outlook across the business." icon="cashflow">
            <x-slot name="actions">
                @if (auth()->user()->can('cash_flow.reports.export'))
                    <x-button href="{{ route('cash_flow.reports') }}" variant="secondary" icon="report">Cash flow statement</x-button>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    @include('cash_flow._tabs')

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Cash & bank balance" :value="money($cashBalance)" icon="banking" tone="primary" />
        <x-stat-card label="Receivables (owed to us)" :value="money($receivables)" icon="arrow-down" tone="info" hint="Outstanding customer invoices" />
        <x-stat-card label="Payables (we owe)" :value="money($payables)" icon="arrow-up" tone="warning" hint="Outstanding supplier invoices" />
        <x-stat-card label="Net position" :value="money($cashBalance + $receivables - $payables)" icon="report" tone="{{ $cashBalance + $receivables - $payables >= 0 ? 'success' : 'danger' }}" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-stat-card label="Cash in this month" :value="money($inflowsMonth)" icon="arrow-down" tone="success" />
        <x-stat-card label="Cash out this month" :value="money($outflowsMonth)" icon="arrow-up" tone="danger" />
        <x-stat-card label="Net this month" :value="money($inflowsMonth - $outflowsMonth)" icon="activity" tone="{{ $inflowsMonth - $outflowsMonth >= 0 ? 'success' : 'danger' }}" />
    </div>

    <!-- Cash flow trend chart -->
    <x-card title="Cash Flow Trend" description="Daily inflows, outflows and net over past 30 days" :padding="false">
        @if (empty($cashFlowChartData['labels']))
            <x-empty-state icon="activity" title="No data" description="Cash flow data will appear once transactions are recorded." />
        @else
            <div class="p-4">
                <x-base-chart
                    :type="'line'"
                    :data="json_encode(['labels' => $cashFlowChartData['labels'], 'datasets' => [
                        ['label' => 'Inflows', 'data' => $cashFlowChartData['in'], 'cbRole' => 'success', 'fill' => true, 'tension' => 0.4],
                        ['label' => 'Outflows', 'data' => $cashFlowChartData['out'], 'cbRole' => 'danger', 'fill' => true, 'tension' => 0.4],
                        ['label' => 'Net', 'data' => $cashFlowChartData['net'], 'cbRole' => 'accent', 'fill' => false, 'borderDash' => [6, 4], 'tension' => 0.4]
                    ]])"
                    :options="json_encode(['responsive' => true, 'plugins' => ['legend' => ['position' => 'bottom'], 'title' => ['display' => true, 'text' => 'Cash Flow (Last 30 Days)']], 'scales' => ['y' => ['title' => ['display' => true, 'text' => 'Amount'], 'beginAtZero' => true]]])"
                    :height="400"
                />
            </div>
        @endif
    </x-card>

    <div class="mt-6">
        <x-card title="Recent activity" :padding="false">
            @if ($activity->isEmpty())
                <x-empty-state icon="activity" title="No activity" description="Cash movements will appear here." />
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
                            @foreach ($activity as $row)
                                <tr>
                                    <td class="text-ink-soft">{{ $row['date'] instanceof \DateTimeInterface ? $row['date']->format('Y-m-d') : $row['date'] }}</td>
                                    <td class="text-ink">{{ $row['source'] }}</td>
                                    <td><span class="font-mono text-xs text-ink-soft">{{ $row['ref'] ?? '—' }}</span></td>
                                    <td class="text-ink-soft">{{ $row['desc'] ?? '—' }}</td>
                                    <td class="text-right font-medium {{ $row['amount'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                        {{ $row['amount'] < 0 ? '−' : '+' }}{{ money(abs($row['amount'])) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($activity as $row)
                        <div class="p-4">
                            <div class="flex items-center gap-2">
                                <span class="text-xs text-ink-soft">{{ $row['date'] instanceof \DateTimeInterface ? $row['date']->format('Y-m-d') : $row['date'] }}</span>
                                <span class="text-sm text-ink">{{ $row['source'] }}</span>
                                <span class="ml-auto font-medium {{ $row['amount'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                    {{ $row['amount'] < 0 ? '−' : '+' }}{{ money(abs($row['amount'])) }}
                                </span>
                            </div>
                            <p class="mt-1 font-mono text-xs text-ink-soft">{{ $row['ref'] ?? '—' }}</p>
                            <p class="mt-0.5 text-xs text-ink-soft break-words">{{ $row['desc'] ?? '—' }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>
    </div>
</x-app-layout>