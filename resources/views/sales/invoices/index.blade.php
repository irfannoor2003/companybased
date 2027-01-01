<x-app-layout :pageTitle="'Invoices'">
    <x-slot name="header">
        <x-page-header
            title="Invoices"
            description="Bill customers, track payments and outstanding balances."
            icon="invoice"
        >
            <x-slot name="actions">
                @if (auth()->user()->can('sales.invoices.export'))
                    <x-export route="sales.invoices.export" />
                @endif
                @if (auth()->user()->can('sales.invoices.create'))
                    <x-button href="{{ route('sales.invoices.create') }}" icon="plus">New invoice</x-button>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <div x-data="{ loaded: false }" x-init="loaded = true">
        {{-- Skeleton: table --}}
        <div x-show="!loaded" class="rounded-xl border border-line bg-surface">
            <div class="border-b border-line px-5 py-4">
                <div class="h-4 w-48 animate-pulse rounded bg-surface-muted"></div>
            </div>
            <div class="p-5 space-y-3">
                @foreach (range(1, 5) as $i)
                    <div class="flex items-center gap-4">
                        <div class="h-3 w-24 animate-pulse rounded bg-surface-muted"></div>
                        <div class="h-3 w-32 animate-pulse rounded bg-surface-muted"></div>
                        <div class="h-3 w-20 animate-pulse rounded bg-surface-muted"></div>
                        <div class="h-3 w-20 animate-pulse rounded bg-surface-muted"></div>
                        <div class="h-5 w-16 animate-pulse rounded-full bg-surface-muted"></div>
                        <div class="ml-auto h-3 w-16 animate-pulse rounded bg-surface-muted"></div>
                        <div class="h-3 w-16 animate-pulse rounded bg-surface-muted"></div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Real content --}}
        <div x-show="loaded" x-cloak>

    <x-card :padding="false">
        <form method="GET" action="{{ route('sales.invoices.index') }}" class="flex flex-wrap items-end gap-3 border-b border-line px-5 py-4">
            <div class="min-w-[220px] flex-1">
                <x-input name="search" label="Search" placeholder="Invoice number…" leadingIcon="search"
                    value="{{ request('search') }}" size="sm" />
            </div>
            <div class="w-56">
                <x-select name="customer" label="Customer" size="sm">
                    <option value="">All customers</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(request('customer') == $customer->id)>{{ $customer->company_name }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="w-44">
                <x-select name="status" label="Status" size="sm">
                    <option value="">Any status</option>
                    @foreach (\App\Models\SalesInvoice::statusOptions() as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="flex gap-2">
                <x-button type="submit" size="sm" icon="filter">Filter</x-button>
                @if (request()->hasAny(['search', 'customer', 'status']))
                    <x-button href="{{ route('sales.invoices.index') }}" variant="ghost" size="sm">Clear</x-button>
                @endif
            </div>
        </form>

        @if ($invoices->isEmpty())
            <x-empty-state icon="invoice" title="No invoices found" description="Create an invoice to start billing." />
        @else
            {{-- Desktop: full table layout. Hidden on mobile. --}}
            <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Customer</th>
                            <th>Issued</th>
                            <th>Due</th>
                            <th>Status</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Balance</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td>
                                    <a href="{{ route('sales.invoices.edit', $invoice) }}" class="font-medium text-ink hover:text-primary-ink">{{ $invoice->displayNumber() }}</a>
                                </td>
                                <td class="text-ink-soft">{{ $invoice->party?->company_name }}</td>
                                <td class="text-ink-soft">{{ $invoice->issue_date?->format('Y-m-d') }}</td>
                                <td class="text-ink-soft">{{ $invoice->due_date?->format('Y-m-d') ?: '—' }}</td>
                                <td><x-sales.status-badge :status="$invoice->status" /></td>
                                <td class="text-right font-medium text-ink">{{ money($invoice->total, $invoice->currency) }}</td>
                                <td class="text-right">
                                    @if ($invoice->balance() > 0)
                                        <span class="font-medium text-rose-600 dark:text-rose-400">{{ money($invoice->balance(), $invoice->currency) }}</span>
                                    @else
                                        <span class="font-medium text-emerald-600 dark:text-emerald-400">{{ money(0, $invoice->currency) }}</span>
                                    @endif
                                </td>
                                    <td class="text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        @if (auth()->user()->can('sales.invoices.view'))
                                            <a href="{{ route('sales.invoices.show', $invoice) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                                <x-icon name="eye" class="size-4" />
                                            </a>
                                        @endif
                                        <a href="{{ route('sales.invoices.edit', $invoice) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                            <x-icon name="edit" class="size-4" />
                                        </a>
                                        @if (auth()->user()->can('sales.invoices.delete'))
                                            <form method="POST" action="{{ route('sales.invoices.destroy', $invoice) }}"
                                                onsubmit="return confirm('Delete invoice {{ $invoice->number }}?');">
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
                @foreach ($invoices as $invoice)
                    <div class="p-4">
                        <div class="flex items-center gap-2">
                            <a href="{{ route('sales.invoices.edit', $invoice) }}" class="font-medium text-ink break-words hover:text-primary-ink">{{ $invoice->displayNumber() }}</a>
                            <span class="ml-auto"><x-sales.status-badge :status="$invoice->status" /></span>
                        </div>
                        <p class="mt-1 text-sm text-ink-soft break-words">{{ $invoice->party?->company_name }}</p>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <dt class="text-xs text-ink-faint">Issued</dt>
                                <dd class="text-ink-soft">{{ $invoice->issue_date?->format('Y-m-d') }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-faint">Due</dt>
                                <dd class="text-ink-soft">{{ $invoice->due_date?->format('Y-m-d') ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-faint">Total</dt>
                                <dd class="font-medium text-ink">{{ money($invoice->total, $invoice->currency) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-faint">Balance</dt>
                                <dd>
                                    @if ($invoice->balance() > 0)
                                        <span class="font-medium text-rose-600 dark:text-rose-400">{{ money($invoice->balance(), $invoice->currency) }}</span>
                                    @else
                                        <span class="font-medium text-emerald-600 dark:text-emerald-400">{{ money(0, $invoice->currency) }}</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>
                        <div class="mt-3 flex flex-wrap items-center gap-1">
                            @if (auth()->user()->can('sales.invoices.view'))
                                <a href="{{ route('sales.invoices.show', $invoice) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                    <x-icon name="eye" class="size-4" />
                                </a>
                            @endif
                            <a href="{{ route('sales.invoices.edit', $invoice) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                <x-icon name="edit" class="size-4" />
                            </a>
                            @if (auth()->user()->can('sales.invoices.delete'))
                                <form method="POST" action="{{ route('sales.invoices.destroy', $invoice) }}"
                                    onsubmit="return confirm('Delete invoice {{ $invoice->number }}?');">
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

        @if ($invoices->hasPages())
            <div class="px-5 py-4">
                {{ $invoices->links() }}
            </div>
        @endif
    </x-card>
    </div> {{-- end real content --}}
</x-app-layout>
