<x-app-layout :pageTitle="'Statement — '.$customer->company_name">
    <x-slot name="header">
        <x-page-header :title="$customer->company_name" description="Account statement" icon="report">
            <x-slot name="actions">
                @if (auth()->user()->can('sales.statements.export'))
                    <x-button href="{{ route('sales.customers.statement.pdf', $customer) }}" variant="secondary" icon="printer">PDF</x-button>
                    <x-button href="{{ route('sales.customers.statement.export', $customer) }}" variant="secondary" icon="export">Export CSV</x-button>
                @endif
                <x-button href="{{ route('sales.customers.show', $customer) }}" variant="secondary" icon="arrow-left">Customer</x-button>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-card title="Opening / billed">
            <p class="text-xl font-semibold text-ink">{{ money($ledger->where('type', 'Invoice')->sum('debit'), $customer->currency) }}</p>
            @if ($customer->openingBalance() != 0.0)
                <p class="mt-1 text-xs text-ink-faint">
                    Plus opening balance of {{ money(abs($customer->openingBalance()), $customer->currency) }}
                    {{ $customer->openingBalance() > 0 ? 'owed' : 'in credit' }} brought forward.
                </p>
            @endif
        </x-card>
        <x-card title="Credits & payments">
            <p class="text-xl font-semibold text-emerald-600 dark:text-emerald-400">{{ money($ledger->sum('credit') ?? 0, $customer->currency) }}</p>
        </x-card>
        <x-card title="Closing balance">
            <p class="text-xl font-semibold {{ $customer->balance() > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                {{ money($customer->balance(), $customer->currency) }}
            </p>
        </x-card>
    </div>

    <x-card :padding="false" class="mt-6">
        <div class="border-b border-line px-5 py-4">
            <h2 class="text-sm font-semibold text-ink">Ledger</h2>
        </div>

        @if ($ledger->isEmpty())
            <x-empty-state icon="report" title="No activity" description="No invoices, payments or credit notes on record." />
        @else
            {{-- Desktop: full table layout. Hidden on mobile. --}}
            <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Reference</th>
                            <th class="text-right">Debit</th>
                            <th class="text-right">Credit</th>
                            <th class="text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ledger as $entry)
                            <tr>
                                <td class="text-ink-soft">{{ $entry['date']?->format('Y-m-d') }}</td>
                                <td>
                                    <x-badge color="{{ $entry['type'] === 'Invoice' ? 'info' : 'success' }}" dot>{{ $entry['type'] }}</x-badge>
                                </td>
                                <td>
                                    @if (! empty($entry['url']))
                                        <a href="{{ $entry['url'] }}" class="font-medium text-primary-ink hover:underline">{{ $entry['reference'] }}</a>
                                    @else
                                        <span class="text-ink-soft">{{ $entry['reference'] }}</span>
                                    @endif
                                </td>
                                <td class="text-right text-ink">{{ $entry['debit'] !== null ? money($entry['debit'], $customer->currency) : '—' }}</td>
                                <td class="text-right text-emerald-600 dark:text-emerald-400">{{ $entry['credit'] !== null ? money($entry['credit'], $customer->currency) : '—' }}</td>
                                <td class="text-right font-medium text-ink">{{ money($entry['balance'], $customer->currency) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: table hidden; separate div cards instead. --}}
            <div class="sm:hidden divide-y divide-line">
                @foreach ($ledger as $entry)
                    <div class="p-4">
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-ink-soft">{{ $entry['date']?->format('Y-m-d') }}</span>
                            <x-badge color="{{ $entry['type'] === 'Invoice' ? 'info' : 'success' }}" dot>{{ $entry['type'] }}</x-badge>
                            <span class="ml-auto font-medium text-ink">{{ money($entry['balance'], $customer->currency) }}</span>
                        </div>
                        <p class="mt-1 text-sm break-words">
                            @if (! empty($entry['url']))
                                <a href="{{ $entry['url'] }}" class="font-medium text-primary-ink hover:underline">{{ $entry['reference'] }}</a>
                            @else
                                <span class="text-ink-soft">{{ $entry['reference'] }}</span>
                            @endif
                        </p>
                        <dl class="mt-1 grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <dt class="text-xs text-ink-faint">Debit</dt>
                                <dd class="text-ink">{{ $entry['debit'] !== null ? money($entry['debit'], $customer->currency) : '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-faint">Credit</dt>
                                <dd class="text-emerald-600 dark:text-emerald-400">{{ $entry['credit'] !== null ? money($entry['credit'], $customer->currency) : '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>
</x-app-layout>
