<x-app-layout :pageTitle="'Write-Offs'">
    <x-slot name="header">
        <x-page-header title="Write-Offs" description="Record damaged, expired or lost stock." icon="trash">
            <x-slot name="actions">
                @if (auth()->user()->can('inventory.write_offs.export'))
                    <x-export route="inventory.write_offs.export" />
                @endif
                @if (auth()->user()->can('inventory.write_offs.create'))
                    <x-button href="{{ route('inventory.write_offs.create') }}" icon="plus">New write-off</x-button>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <x-card :padding="false">
        <form method="GET" action="{{ route('inventory.write_offs.index') }}" class="flex flex-wrap items-end gap-3 border-b border-line px-5 py-4">
            <div class="min-w-[220px] flex-1">
                <x-input name="search" label="Search" placeholder="Write-off number…" leadingIcon="search"
                    value="{{ request('search') }}" size="sm" />
            </div>
            <div class="w-48">
                <x-select name="warehouse" label="Warehouse" size="sm">
                    <option value="">Any warehouse</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(request('warehouse') == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="w-40">
                <x-select name="status" label="Status" size="sm">
                    <option value="">Any status</option>
                    @foreach (\App\Models\InventoryWriteOff::statusOptions() as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="flex gap-2">
                <x-button type="submit" size="sm" icon="filter">Filter</x-button>
                @if (request()->hasAny(['search', 'warehouse', 'status']))
                    <x-button href="{{ route('inventory.write_offs.index') }}" variant="ghost" size="sm">Clear</x-button>
                @endif
            </div>
        </form>

        @if ($writeOffs->isEmpty())
            <x-empty-state icon="trash" title="No write-offs" description="Record write-offs to remove damaged or expired stock." />
        @else
            {{-- Desktop: full table layout. Hidden on mobile. --}}
            <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Number</th>
                            <th>Warehouse</th>
                            <th>Date</th>
                            <th>Reason</th>
                            <th class="text-right">Items</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($writeOffs as $writeOff)
                            <tr>
                                <td class="font-mono text-xs font-medium text-primary-ink">{{ $writeOff->number }}</td>
                                <td class="text-ink-soft">{{ $writeOff->warehouse?->name }}</td>
                                <td class="whitespace-nowrap text-ink-soft">{{ $writeOff->write_off_date?->format('Y-m-d') }}</td>
                                <td class="max-w-[200px] truncate text-ink-soft">{{ $writeOff->reason ?? '—' }}</td>
                                <td class="text-right text-ink-soft">{{ $writeOff->items_count ?? $writeOff->items()->count() }}</td>
                                <td><x-inventory.status-badge :status="$writeOff->status" /></td>
                                <td class="text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        @if (auth()->user()->can('inventory.write_offs.view'))
                                            <a href="{{ route('inventory.write_offs.show', $writeOff) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                                <x-icon name="eye" class="size-4" />
                                            </a>
                                        @endif
                                        @if (auth()->user()->can('inventory.write_offs.edit'))
                                            <a href="{{ route('inventory.write_offs.edit', $writeOff) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                                <x-icon name="edit" class="size-4" />
                                            </a>
                                            @if (auth()->user()->can('inventory.write_offs.delete'))
                                                <form method="POST" action="{{ route('inventory.write_offs.destroy', $writeOff) }}"
                                                    onsubmit="return confirm('Delete write-off {{ $writeOff->number }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn-ghost btn-icon btn-sm text-rose-500 dark:text-rose-400" title="Delete">
                                                        <x-icon name="trash" class="size-4" />
                                                    </button>
                                                </form>
                                            @endif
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
                @foreach ($writeOffs as $writeOff)
                    <div class="p-4">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-medium text-primary-ink">{{ $writeOff->number }}</span>
                            <span class="text-xs text-ink-soft">{{ $writeOff->write_off_date?->format('Y-m-d') }}</span>
                            <span class="ml-auto"><x-inventory.status-badge :status="$writeOff->status" /></span>
                        </div>
                        <p class="mt-2 text-sm text-ink-soft break-words">{{ $writeOff->warehouse?->name }}</p>
                        <p class="mt-1 text-xs text-ink-soft break-words">Reason: {{ $writeOff->reason ?? '—' }}</p>
                        <p class="mt-1 text-xs text-ink-faint">Items: {{ $writeOff->items_count ?? $writeOff->items()->count() }}</p>
                        <div class="mt-3 flex flex-wrap items-center gap-1">
                            @if (auth()->user()->can('inventory.write_offs.view'))
                                <a href="{{ route('inventory.write_offs.show', $writeOff) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                    <x-icon name="eye" class="size-4" />
                                </a>
                            @endif
                            @if (auth()->user()->can('inventory.write_offs.edit'))
                                <a href="{{ route('inventory.write_offs.edit', $writeOff) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                    <x-icon name="edit" class="size-4" />
                                </a>
                                @if (auth()->user()->can('inventory.write_offs.delete'))
                                    <form method="POST" action="{{ route('inventory.write_offs.destroy', $writeOff) }}"
                                        onsubmit="return confirm('Delete write-off {{ $writeOff->number }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-ghost btn-icon btn-sm text-rose-500 dark:text-rose-400" title="Delete">
                                            <x-icon name="trash" class="size-4" />
                                        </button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($writeOffs->hasPages())
            <div class="px-5 py-4">
                {{ $writeOffs->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
