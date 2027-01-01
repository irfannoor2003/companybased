<x-app-layout :pageTitle="'Inventory Reports'">
    <x-slot name="header">
        <x-page-header
            title="Inventory Reports"
            description="Stock on hand, valuation at product cost, stock movements and reorder alerts."
            icon="inventory"
        >
        </x-page-header>
    </x-slot>

    <x-card class="mb-6">
        <x-report-filter :action="route('reports.inventory')" />
    </x-card>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-stat-card label="Stock keeping units" :value="number_format($stats['skus'])" icon="inventory" tone="primary" />
        <x-stat-card label="Units on hand" :value="number_format($stats['units'], 3, '.', ',')" icon="package" tone="info" />
        <x-stat-card label="Stock value" :value="money($stats['value'])" icon="money" tone="success" hint="Valued at product cost" />
        <x-stat-card label="Warehouses" :value="number_format($stats['warehouses'])" icon="building" tone="neutral" />
        <x-stat-card label="Movements" :value="number_format($stats['movements'])" icon="activity" tone="warning" hint="Period {{ $from }} to {{ $to }}" />
        <x-stat-card label="Reorder alerts" :value="number_format($stats['low'])" icon="chart" tone="danger" hint="At or below reorder level" />
    </div>

    @php
        $movementLabels = [
            'initial' => 'Initial stock',
            'adjustment' => 'Adjustment',
            'transfer_in' => 'Transfer in',
            'transfer_out' => 'Transfer out',
            'write_off' => 'Write-off',
            'production_in' => 'Production in',
            'production_out' => 'Production out',
            'purchase_in' => 'Purchase receipt',
            'incoming_shipment' => 'Incoming shipment',
        ];
    @endphp

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-card title="Stock on Hand" description="Per warehouse" :padding="false">
            @if ($stockRows->isEmpty())
                <x-empty-state icon="inventory" title="No stock" description="Receive or adjust stock to see on-hand levels." />
            @else
                {{-- Desktop: full table layout. Hidden on mobile. --}}
                <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th>Warehouse</th>
                                <th class="text-right">On hand</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($stockRows as $row)
                                <tr>
                                    <td class="font-medium text-ink">{{ $row->item?->product?->name ?? '—' }}</td>
                                    <td class="font-mono text-ink-soft">{{ $row->item?->product?->sku ?? '—' }}</td>
                                    <td class="text-ink-soft">{{ $row->warehouse?->name ?? '—' }}</td>
                                    <td class="text-right font-medium text-ink">{{ number_format((float) $row->quantity, 3, '.', ',') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($stockRows as $row)
                        <div class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <p class="min-w-0 flex-1 font-medium text-ink break-words">{{ $row->item?->product?->name ?? '—' }}</p>
                                <span class="font-medium text-ink">{{ number_format((float) $row->quantity, 3, '.', ',') }}</span>
                            </div>
                            <p class="mt-0.5 text-xs text-ink-soft break-words">{{ $row->item?->product?->sku ?? '—' }} · {{ $row->warehouse?->name ?? '—' }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="border-t border-line px-4 py-3">
                    {{ $stockRows->links() }}
                </div>
            @endif
        </x-card>

        <x-card title="Inventory Valuation" description="On hand × product cost" :padding="false">
            @if ($valuation->isEmpty())
                <x-empty-state icon="money" title="No valuables" description="Configure cost prices on products with stock to see valuation." />
            @else
                {{-- Desktop: full table layout. Hidden on mobile. --}}
                <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th class="text-right">On hand</th>
                                <th class="text-right">Cost</th>
                                <th class="text-right">Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($valuation as $row)
                                <tr>
                                    <td class="font-medium text-ink">{{ $row['name'] }}</td>
                                    <td class="font-mono text-ink-soft">{{ $row['sku'] }}</td>
                                    <td class="text-right text-ink-soft">{{ number_format((float) $row['qty'], 3, '.', ',') }}</td>
                                    <td class="text-right text-ink-soft">{{ money($row['cost']) }}</td>
                                    <td class="text-right font-medium text-ink">{{ money($row['value']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-line bg-surface-muted/50">
                                <td class="font-semibold text-ink" colspan="4">Total stock value</td>
                                <td class="text-right font-bold text-ink">{{ money($valuation->sum('value')) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($valuation as $row)
                        <div class="px-4 py-3">
                            <p class="font-medium text-ink break-words">{{ $row['name'] }}</p>
                            <p class="mt-0.5 font-mono text-xs text-ink-soft break-words">{{ $row['sku'] }}</p>
                            <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                                <div>
                                    <dt class="text-xs text-ink-faint">On hand</dt>
                                    <dd class="text-ink-soft">{{ number_format((float) $row['qty'], 3, '.', ',') }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Cost</dt>
                                    <dd class="text-ink-soft">{{ money($row['cost']) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Value</dt>
                                    <dd class="font-medium text-ink">{{ money($row['value']) }}</dd>
                                </div>
                            </dl>
                        </div>
                    @endforeach
                    <div class="flex items-center justify-between bg-surface-muted/50 px-4 py-3">
                        <span class="font-semibold text-ink">Total stock value</span>
                        <span class="font-bold text-ink">{{ money($valuation->sum('value')) }}</span>
                    </div>
                </div>
            @endif
        </x-card>

        <x-card title="Stock Movements" description="{{ $from }} to {{ $to }}" :padding="false">
            @if ($movements->isEmpty())
                <x-empty-state icon="activity" title="No movements" description="No stock movements match the selected period." />
            @else
                {{-- Desktop: full table layout. Hidden on mobile. --}}
                <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Product</th>
                                <th>Warehouse</th>
                                <th>Type</th>
                                <th class="text-right">Change</th>
                                <th>Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($movements as $mvt)
                                <tr>
                                    <td class="whitespace-nowrap font-mono text-ink-soft">{{ $mvt->created_at?->format('Y-m-d H:i') }}</td>
                                    <td class="font-medium text-ink">{{ $mvt->item?->product?->name ?? '—' }}</td>
                                    <td class="text-ink-soft">{{ $mvt->warehouse?->name ?? '—' }}</td>
                                    <td>
                                        <x-badge :value="$movementLabels[$mvt->movement_type] ?? ucfirst($mvt->movement_type)" :color="$mvt->quantity_change >= 0 ? 'info' : 'neutral'" />
                                    </td>
                                    <td class="text-right font-medium {{ (float) $mvt->quantity_change >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                        {{ (float) $mvt->quantity_change >= 0 ? '+' : '' }}{{ number_format((float) $mvt->quantity_change, 3, '.', ',') }}
                                    </td>
                                    <td class="text-ink-soft">{{ $mvt->note }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($movements as $mvt)
                        <div class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs text-ink-soft">{{ $mvt->created_at?->format('Y-m-d H:i') }}</span>
                                <span class="ml-auto font-medium {{ (float) $mvt->quantity_change >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    {{ (float) $mvt->quantity_change >= 0 ? '+' : '' }}{{ number_format((float) $mvt->quantity_change, 3, '.', ',') }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm font-medium text-ink break-words">{{ $mvt->item?->product?->name ?? '—' }}</p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                                <span class="break-words">{{ $mvt->warehouse?->name ?? '—' }}</span>
                                <x-badge :value="$movementLabels[$mvt->movement_type] ?? ucfirst($mvt->movement_type)" :color="$mvt->quantity_change >= 0 ? 'info' : 'neutral'" />
                            </div>
                            @if ($mvt->note)
                                <p class="mt-1 text-xs text-ink-soft break-words">{{ $mvt->note }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="border-t border-line px-4 py-3">
                    {{ $movements->links() }}
                </div>
            @endif
        </x-card>

        <x-card title="Reorder Alerts" description="Items at or below their reorder level" :padding="false">
            @if ($reorder->isEmpty())
                <x-empty-state icon="chart" title="All stocked" description="No items are at or below their reorder level." />
            @else
                {{-- Desktop: full table layout. Hidden on mobile. --}}
                <div class="hidden sm:block table-wrap !border-0 !rounded-none">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>SKU</th>
                                <th class="text-right">On hand</th>
                                <th class="text-right">Reorder level</th>
                                <th class="text-right">Suggested order</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reorder as $row)
                                <tr>
                                    <td class="font-medium text-ink">{{ $row['name'] }}</td>
                                    <td class="font-mono text-ink-soft">{{ $row['sku'] }}</td>
                                    <td class="text-right font-medium text-rose-600 dark:text-rose-400">{{ number_format($row['on_hand'], 3, '.', ',') }}</td>
                                    <td class="text-right text-ink-soft">{{ number_format($row['reorder_level'], 3, '.', ',') }}</td>
                                    <td class="text-right text-ink-soft">{{ $row['reorder_quantity'] > 0 ? number_format($row['reorder_quantity'], 3, '.', ',') : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile: table hidden; separate div cards instead. --}}
                <div class="sm:hidden divide-y divide-line">
                    @foreach ($reorder as $row)
                        <div class="px-4 py-3">
                            <p class="font-medium text-ink break-words">{{ $row['name'] }}</p>
                            <p class="mt-0.5 font-mono text-xs text-ink-soft break-words">{{ $row['sku'] }}</p>
                            <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                                <div>
                                    <dt class="text-xs text-ink-faint">On hand</dt>
                                    <dd class="font-medium text-rose-600 dark:text-rose-400">{{ number_format($row['on_hand'], 3, '.', ',') }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Reorder level</dt>
                                    <dd class="text-ink-soft">{{ number_format($row['reorder_level'], 3, '.', ',') }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-ink-faint">Suggested</dt>
                                    <dd class="text-ink-soft">{{ $row['reorder_quantity'] > 0 ? number_format($row['reorder_quantity'], 3, '.', ',') : '—' }}</dd>
                                </div>
                            </dl>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>

        <!-- New: Valuation Trend Chart -->
        <x-card title="Valuation Trend" description="Monthly stock value over selected period" :padding="false">
            @if (empty($stockChartData['labels']))
                <x-empty-state icon="chart" title="No data" description="Stock valuation data available once movements are recorded for the period." />
            @else
                <div class="p-4">
                    <x-base-chart
                        :type="'line'"
                        :data="$stockChartJson"
                        :options="$stockOptionsJson"
                        :height="400"
                    />
                </div>
            @endif
        </x-card>

        <!-- New: On-Hand by Warehouse Chart -->
        <x-card title="Stock by Warehouse" description="On-hand quantities across warehouses" :padding="false">
            @if (empty($warehouseChartData['labels']))
                <x-empty-state icon="building" title="No warehouse data" description="Warehouse stock data will appear here." />
            @else
                <div class="p-4">
                    <x-base-chart
                        :type="'bar'"
                        :data="$warehouseChartJson"
                        :options="$warehouseOptionsJson"
                        :height="400"
                    />
                </div>
            @endif
        </x-card>
    </div>
</x-app-layout>