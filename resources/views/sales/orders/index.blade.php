<x-app-layout :pageTitle="'Orders'">
    <x-slot name="header">
        <x-page-header
            title="Orders"
            description="Confirmed sales orders through packing, shipping and delivery."
            icon="orders"
        >
            <x-slot name="actions">
                @if (auth()->user()->can('sales.orders.export'))
                    <x-export route="sales.orders.export" />
                @endif
                @if (auth()->user()->can('sales.orders.create'))
                    <x-button href="{{ route('sales.orders.create') }}" icon="plus">New order</x-button>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <x-card :padding="false">
        <form method="GET" action="{{ route('sales.orders.index') }}" class="flex flex-wrap items-end gap-3 border-b border-line px-5 py-4">
            <div class="min-w-[220px] flex-1">
                <x-input name="search" label="Search" placeholder="Order number…" leadingIcon="search"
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
                    @foreach (\App\Models\SalesOrder::statusOptions() as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="flex gap-2">
                <x-button type="submit" size="sm" icon="filter">Filter</x-button>
                @if (request()->hasAny(['search', 'customer', 'status']))
                    <x-button href="{{ route('sales.orders.index') }}" variant="ghost" size="sm">Clear</x-button>
                @endif
            </div>
        </form>

        @if ($orders->isEmpty())
            <x-empty-state icon="orders" title="No orders found" description="Create or convert a quote into an order." />
        @else
            {{-- Desktop: full table layout. Hidden on mobile. --}}
            <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Issued</th>
                            <th>Expected delivery</th>
                            <th>Status</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td>
                                    <a href="{{ route('sales.orders.edit', $order) }}" class="font-medium text-ink hover:text-primary-ink">{{ $order->number }}</a>
                                </td>
                                <td class="text-ink-soft">{{ $order->customer?->company_name }}</td>
                                <td class="text-ink-soft">{{ $order->issue_date?->format('Y-m-d') }}</td>
                                <td class="text-ink-soft">{{ $order->expected_delivery_date?->format('Y-m-d') ?: '—' }}</td>
                                <td><x-sales.status-badge :status="$order->status" /></td>
                                <td class="text-right font-medium text-ink">{{ money($order->total, $order->currency) }}</td>
                                <td class="text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        @if (auth()->user()->can('sales.orders.confirm') && $order->status === 'draft')
                                            <form method="POST" action="{{ route('sales.orders.confirm', $order) }}">
                                                @csrf
                                                <button type="submit" class="btn-ghost btn-icon btn-sm" title="Confirm order">
                                                    <x-icon name="check-circle" class="size-4" />
                                                </button>
                                            </form>
                                        @endif
                                        @if (auth()->user()->can('sales.orders.view'))
                                            <a href="{{ route('sales.orders.show', $order) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                                <x-icon name="eye" class="size-4" />
                                            </a>
                                        @endif
                                        <a href="{{ route('sales.orders.edit', $order) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                            <x-icon name="edit" class="size-4" />
                                        </a>
                                        @if (auth()->user()->can('sales.orders.delete'))
                                            <form method="POST" action="{{ route('sales.orders.destroy', $order) }}"
                                                onsubmit="return confirm('Delete order {{ $order->number }}?');">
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
                @foreach ($orders as $order)
                    <div class="p-4">
                        <div class="flex items-center gap-2">
                            <a href="{{ route('sales.orders.edit', $order) }}" class="font-medium text-ink break-words hover:text-primary-ink">{{ $order->number }}</a>
                            <span class="ml-auto"><x-sales.status-badge :status="$order->status" /></span>
                        </div>
                        <p class="mt-1 text-sm text-ink-soft break-words">{{ $order->customer?->company_name }}</p>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <dt class="text-xs text-ink-faint">Issued</dt>
                                <dd class="text-ink-soft">{{ $order->issue_date?->format('Y-m-d') }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-faint">Expected delivery</dt>
                                <dd class="text-ink-soft">{{ $order->expected_delivery_date?->format('Y-m-d') ?: '—' }}</dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-xs text-ink-faint">Total</dt>
                                <dd class="font-medium text-ink">{{ money($order->total, $order->currency) }}</dd>
                            </div>
                        </dl>
                        <div class="mt-3 flex flex-wrap items-center gap-1">
                            @if (auth()->user()->can('sales.orders.confirm') && $order->status === 'draft')
                                <form method="POST" action="{{ route('sales.orders.confirm', $order) }}">
                                    @csrf
                                    <button type="submit" class="btn-ghost btn-icon btn-sm" title="Confirm order">
                                        <x-icon name="check-circle" class="size-4" />
                                    </button>
                                </form>
                            @endif
                            @if (auth()->user()->can('sales.orders.view'))
                                <a href="{{ route('sales.orders.show', $order) }}" class="btn-ghost btn-icon btn-sm" title="View">
                                    <x-icon name="eye" class="size-4" />
                                </a>
                            @endif
                            <a href="{{ route('sales.orders.edit', $order) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                <x-icon name="edit" class="size-4" />
                            </a>
                            @if (auth()->user()->can('sales.orders.delete'))
                                <form method="POST" action="{{ route('sales.orders.destroy', $order) }}"
                                    onsubmit="return confirm('Delete order {{ $order->number }}?');">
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

        @if ($orders->hasPages())
            <div class="px-5 py-4">
                {{ $orders->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
