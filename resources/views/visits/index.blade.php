<x-app-layout :pageTitle="'Visits'">
    <x-slot name="header">
        <x-page-header title="Visits" description="Plan and track field customer visits with pit-stops." icon="visits">
            <x-slot name="actions">
                @if (auth()->user()->can('visits.visits.export'))
                    <x-export route="visits.export" />
                @endif
                @if (auth()->user()->can('visits.visits.create'))
                    <x-button href="{{ route('visits.create') }}" icon="plus">New visit</x-button>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    @include('visits._tabs')

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-4">
        <x-stat-card label="Pending" :value="$pending" icon="clock" tone="warning" />
        <x-stat-card label="In progress" :value="$started" icon="zap" tone="info" />
        <x-stat-card label="Completed" :value="$completed" icon="check" tone="success" />
        <x-stat-card label="Scheduled today" :value="$today" icon="calendar" tone="primary" />
    </div>

    <div class="mt-6">
        <x-card :padding="false">
            <form method="GET" action="{{ route('visits.index') }}" class="flex flex-wrap items-end gap-3 border-b border-line px-5 py-4">
                <div class="min-w-[220px] flex-1">
                    <x-input name="search" label="Search" placeholder="Visit number, purpose, customer…" leadingIcon="search"
                        value="{{ request('search') }}" size="sm" />
                </div>
                <div class="w-40">
                    <x-select name="status" label="Status" size="sm">
                        <option value="">Any status</option>
                        @foreach (\App\Models\Visit::statusOptions() as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </x-select>
                </div>
                @if (! $isSalesman)
                    <div class="w-48">
                        <x-select name="sales_rep_id" label="Sales rep" size="sm">
                            <option value="">All reps</option>
                            @foreach ($salesReps as $rep)
                                <option value="{{ $rep->id }}" @selected(request('sales_rep_id') == $rep->id)>{{ $rep->fullName() }}</option>
                            @endforeach
                        </x-select>
                    </div>
                @endif
                <div class="w-40">
                    <x-input name="from" label="From" type="date" value="{{ request('from') }}" size="sm" />
                </div>
                <div class="w-40">
                    <x-input name="to" label="To" type="date" value="{{ request('to') }}" size="sm" />
                </div>
                <div class="flex gap-2">
                    <x-button type="submit" size="sm" icon="filter">Filter</x-button>
                    @if (request()->hasAny(['search', 'status', 'sales_rep_id', 'from', 'to']))
                        <x-button href="{{ route('visits.index') }}" variant="ghost" size="sm">Clear</x-button>
                    @endif
                </div>
            </form>

            @if ($visits->isEmpty())
                <x-empty-state icon="visits" title="No visits" description="Schedule a customer visit to get started." />
            @else
                {{-- Desktop: full table layout. Hidden on mobile. --}}
                <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Visit</th>
                                <th>Customer</th>
                                @if (! $isSalesman)
                                    <th>Sales rep</th>
                                @endif
                                <th>Scheduled</th>
                                <th class="text-right">Pit stops</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($visits as $visit)
                                <tr>
                                    <td>
                                        <a href="{{ route('visits.show', $visit) }}" class="font-mono font-medium text-ink hover:text-primary-ink">
                                            {{ $visit->visit_number }}
                                        </a>
                                        @if ($visit->purpose)
                                            <span class="block text-xs text-ink-faint">{{ $visit->purpose }}</span>
                                        @endif
                                    </td>
                                    <td class="text-ink-soft">{{ $visit->customer?->company_name ?: '—' }}</td>
                                    @if (! $isSalesman)
                                        <td class="text-ink-soft">{{ $visit->salesRep?->fullName() ?: '—' }}</td>
                                    @endif
                                    <td class="text-ink-soft">{{ $visit->scheduled_at?->format('Y-m-d') ?: '—' }}</td>
                                    <td class="text-right text-ink-soft">{{ $visit->pit_stops_count }}</td>
                                    <td><x-visits.status-badge :status="$visit->status" /></td>
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-1">
                                            <a href="{{ route('visits.show', $visit) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                                <x-icon name="eye" class="size-4" />
                                            </a>
                                            @if (auth()->user()->can('visits.visits.edit'))
                                                <a href="{{ route('visits.edit', $visit) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                                    <x-icon name="edit" class="size-4" />
                                                </a>
                                            @endif
                                            @if (auth()->user()->can('visits.visits.delete'))
                                                <form method="POST" action="{{ route('visits.destroy', $visit) }}"
                                                    onsubmit="return confirm('Delete visit {{ $visit->visit_number }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn-ghost btn-icon btn-sm text-rose-500 dark:text-rose-400" title="Delete">
                                                        <x-icon name="trash" class="size-4" />
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($visits as $visit)
                        <div class="p-4">
                            <div class="flex items-center gap-2">
                                <a href="{{ route('visits.show', $visit) }}" class="font-mono font-medium text-ink break-words hover:text-primary-ink">{{ $visit->visit_number }}</a>
                                <span class="ml-auto"><x-visits.status-badge :status="$visit->status" /></span>
                            </div>
                            @if ($visit->purpose)
                                <p class="text-xs text-ink-faint break-words">{{ $visit->purpose }}</p>
                            @endif
                            <dl class="mt-2 grid grid-cols-2 gap-2 text-sm">
                                <div class="col-span-2">
                                    <dt class="text-xs text-ink-faint">Customer</dt>
                                    <dd class="text-ink-soft break-words">{{ $visit->customer?->company_name ?: '—' }}</dd>
                                </div>
                                @if (! $isSalesman)
                                    <div>
                                        <dt class="text-xs text-ink-faint">Sales rep</dt>
                                        <dd class="text-ink-soft break-words">{{ $visit->salesRep?->fullName() ?: '—' }}</dd>
                                    </div>
                                @endif
                                <div>
                                    <dt class="text-xs text-ink-faint">Scheduled</dt>
                                    <dd class="text-ink-soft">{{ $visit->scheduled_at?->format('Y-m-d') ?: '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Pit stops</dt>
                                    <dd class="text-ink-soft">{{ $visit->pit_stops_count }}</dd>
                                </div>
                            </dl>
                            <div class="mt-3 flex flex-wrap items-center gap-1">
                                <a href="{{ route('visits.show', $visit) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                    <x-icon name="eye" class="size-4" />
                                </a>
                                @if (auth()->user()->can('visits.visits.edit'))
                                    <a href="{{ route('visits.edit', $visit) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                        <x-icon name="edit" class="size-4" />
                                    </a>
                                @endif
                                @if (auth()->user()->can('visits.visits.delete'))
                                    <form method="POST" action="{{ route('visits.destroy', $visit) }}"
                                        onsubmit="return confirm('Delete visit {{ $visit->visit_number }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost btn-icon btn-sm text-rose-500 dark:text-rose-400" title="Delete">
                                            <x-icon name="trash" class="size-4" />
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($visits->hasPages())
                <div class="px-5 py-4">
                    {{ $visits->links() }}
                </div>
            @endif
        </x-card>
    </div>
</x-app-layout>