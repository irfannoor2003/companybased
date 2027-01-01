<x-app-layout :pageTitle="'Payment in'">
    <x-slot name="header">
        <x-page-header
            title="Payments in"
            description="Payments received from customers against their invoices."
            icon="money"
        >
            <x-slot name="actions">
                @if (auth()->user()->can('sales.sales_payments.export'))
                    <x-export route="sales.sales_payments.export" />
                @endif
                @if (auth()->user()->can('sales.sales_payments.create'))
                    <x-button href="{{ route('sales.sales_payments.create') }}" icon="plus">New payment</x-button>
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <x-card :padding="false">
        <form method="GET" action="{{ route('sales.sales_payments.index') }}" class="flex flex-wrap items-end gap-3 border-b border-line px-5 py-4">
            <div class="min-w-[220px] flex-1">
                <x-input name="search" label="Search" placeholder="Payment number…" leadingIcon="search"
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
            <div class="w-40">
                <x-select name="method" label="Method" size="sm">
                    <option value="">Any method</option>
                    @foreach (\App\Models\SalesPayment::methodOptions() as $method)
                        <option value="{{ $method }}" @selected(request('method') === $method)>{{ ucwords(str_replace('_', ' ', $method)) }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="flex gap-2">
                <x-button type="submit" size="sm" icon="filter">Filter</x-button>
                @if (request()->hasAny(['search', 'customer', 'method']))
                    <x-button href="{{ route('sales.sales_payments.index') }}" variant="ghost" size="sm">Clear</x-button>
                @endif
            </div>
        </form>

        @if ($payments->isEmpty())
            <x-empty-state icon="money" title="No payments in found" description="Record a payment received from a customer." />
        @else
            {{-- Desktop: full table layout. Hidden on mobile. --}}
            <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Payment</th>
                            <th>Customer</th>
                            <th>Invoice</th>
                            <th>Date</th>
                            <th>Method</th>
                            <th class="text-right">Amount</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td>
                                    <a href="{{ route('sales.sales_payments.edit', $payment) }}" class="font-medium text-ink hover:text-primary-ink">{{ $payment->number }}</a>
                                </td>
                                <td class="text-ink-soft">{{ $payment->customer?->company_name }}</td>
                                <td class="text-ink-soft">{{ $payment->invoice?->number ?: '—' }}</td>
                                <td class="text-ink-soft">{{ $payment->payment_date?->format('Y-m-d') }}</td>
                                <td class="text-ink-soft">{{ ucwords(str_replace('_', ' ', $payment->method)) }}</td>
                                <td class="text-right font-medium text-ink">{{ money($payment->amount, $payment->currency) }}</td>
                                <td class="text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="{{ route('sales.sales_payments.show', $payment) }}" class="btn-ghost btn-icon btn-sm" title="Preview">
                                            <x-icon name="eye" class="size-4" />
                                        </a>
                                        <a href="{{ route('sales.sales_payments.pdf', $payment) }}" class="btn-ghost btn-icon btn-sm" title="Download PDF">
                                            <x-icon name="download" class="size-4" />
                                        </a>
                                        <a href="{{ route('sales.sales_payments.edit', $payment) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                            <x-icon name="edit" class="size-4" />
                                        </a>
                                        @if (auth()->user()->can('sales.sales_payments.delete'))
                                            <form method="POST" action="{{ route('sales.sales_payments.destroy', $payment) }}"
                                                onsubmit="return confirm('Delete payment {{ $payment->number }}?');">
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
                @foreach ($payments as $payment)
                    <div class="p-4">
                        <div class="flex items-center gap-2">
                            <a href="{{ route('sales.sales_payments.edit', $payment) }}" class="font-medium text-ink break-words hover:text-primary-ink">{{ $payment->number }}</a>
                            <span class="ml-auto font-medium text-ink">{{ money($payment->amount, $payment->currency) }}</span>
                        </div>
                        <p class="mt-1 text-sm text-ink-soft break-words">{{ $payment->customer?->company_name }}</p>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                            <div>
                                <dt class="text-xs text-ink-faint">Invoice</dt>
                                <dd class="text-ink-soft">{{ $payment->invoice?->number ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-ink-faint">Date</dt>
                                <dd class="text-ink-soft">{{ $payment->payment_date?->format('Y-m-d') }}</dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-xs text-ink-faint">Method</dt>
                                <dd class="text-ink-soft">{{ ucwords(str_replace('_', ' ', $payment->method)) }}</dd>
                            </div>
                        </dl>
                        <div class="mt-3 flex flex-wrap items-center gap-1">
                            <a href="{{ route('sales.sales_payments.show', $payment) }}" class="btn-ghost btn-icon btn-sm" title="Preview">
                                <x-icon name="eye" class="size-4" />
                            </a>
                            <a href="{{ route('sales.sales_payments.pdf', $payment) }}" class="btn-ghost btn-icon btn-sm" title="Download PDF">
                                <x-icon name="download" class="size-4" />
                            </a>
                            <a href="{{ route('sales.sales_payments.edit', $payment) }}" class="btn-ghost btn-icon btn-sm" title="Edit">
                                <x-icon name="edit" class="size-4" />
                            </a>
                            @if (auth()->user()->can('sales.sales_payments.delete'))
                                <form method="POST" action="{{ route('sales.sales_payments.destroy', $payment) }}"
                                    onsubmit="return confirm('Delete payment {{ $payment->number }}?');">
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

        @if ($payments->hasPages())
            <div class="px-5 py-4">
                {{ $payments->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
