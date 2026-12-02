<x-settings-layout page-title="Fiscal Years">
    <x-page-header title="Fiscal Years" description="Group fiscal periods into named years (e.g. 2026, 2027). Switching year re-scopes balances, ledgers and statements to that year's periods plus its opening balances." icon="calendar">
        <x-slot name="actions">
            @if (auth()->user()->can('settings.fiscal_years.manage'))
                <a href="{{ route('settings.fiscal_years.create') }}" class="x-button icon="plus">New fiscal year</a>
            @endif
        </x-slot>
    </x-page-header>

    @if (session('status'))
        <div class="mt-6">
            <x-alert type="success">{{ session('status') }}</x-alert>
        </div>
    @endif

    @if ($years->isEmpty())
        <x-card title="No fiscal years">
            <p class="text-sm text-ink-soft">No fiscal years exist yet. Create one to start organising periods by year.</p>
        </x-card>
    @else
        <div class="mt-6">
            <table class="min-w-full divide-y divide-line">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-ink-soft uppercase">Year</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-ink-soft uppercase">Range</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-ink-soft uppercase">Periods</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-ink-soft uppercase">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-ink-soft uppercase">Active</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-ink-soft uppercase">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($years as $year)
                        <tr class="hover:bg-surface-muted transition-colors">
                            <td class="px-4 py-3 text-sm font-medium text-ink">{{ $year->name }}</td>
                            <td class="px-4 py-3 text-sm text-ink-soft">{{ $year->start_date?->format('d M Y') }} – {{ $year->end_date?->format('d M Y') }}</td>
                            <td class="px-4 py-3 text-sm text-ink-soft">{{ $year->periods_count }} period{{ $year->periods_count !== 1 ? 's' : '' }}</td>
                            <td class="px-4 py-3 text-sm">
                                <span class="{{ $year->is_closed ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }} font-medium text-xs capitalize">{{ $year->is_closed ? 'closed' : 'open' }}</span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($year->is_current)
                                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-200 px-3 py-1 text-xs font-medium">
                                        <span class="relative flex h-2 w-2"><span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-600"></span></span>
                                        Current
                                    </span>
                                @else
                                    <form method="POST" action="{{ route('settings.fiscal_years.switch', $year) }}" class="inline" onsubmit="return confirm('Switch to fiscal year {{ $year->name }}? Balances and ledgers will be re-scoped to that year.');">
                                        @csrf
                                        <x-button type="submit" variant="ghost" size="sm">Switch to this year</x-button>
                                    </form>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if (!$year->is_closed && !$year->is_current && auth()->user()->can('settings.fiscal_years.manage'))
                                    <form method="POST" action="{{ route('settings.fiscal_years.close', $year) }}" class="inline" onsubmit="return confirm('Close fiscal year {{ $year->name }}? Closing carries closing balances forward to the next year.');">
                                        @csrf
                                        <x-button type="submit" variant="danger" size="sm">Close year</x-button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-settings-layout>
