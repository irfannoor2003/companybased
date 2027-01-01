@props([
    'products' => [],
    'initialItems' => [],
    'currency' => null,
    // Expense-type ledger accounts a bill line can be charged to. Resolved here so
    // every bill form does not have to query the chart of accounts itself.
    'expenseAccounts' => null,
    'expenseCategories' => null,
    // What the tax engine expects on this document's date. Same contract as the
    // sales editor, so purchase forms read identically to sales forms.
    'taxHint' => null,
])

@php
    $expenseAccounts = $expenseAccounts ?? \App\Models\Account::query()
        ->whereIn('type', ['expense', 'asset'])
        ->where('is_active', true)
        ->orderBy('code')
        ->get();

    $expenseCategories = $expenseCategories ?? \App\Models\ExpenseCategory::query()
        ->where('is_active', true)
        ->orderBy('name')
        ->get();

    $productsMap = $products->mapWithKeys(fn ($p) => [
        $p->id => [
            'name' => $p->name,
            'description' => $p->name,
            'unit_price' => (float) $p->cost_price,
            'sku' => $p->sku,
        ],
    ])->all();

    $fmt = function ($v) use ($currency) {
        $code = $currency ?: settings('company.currency', 'USD');

        return (new NumberFormatter('en', NumberFormatter::CURRENCY))->formatCurrency((float) $v, $code);
    };

    // Purchase-side rates in force, so a bill line picks from the catalogue
    // instead of typing a percentage. "No tax" is always offered as 0.
    // Values are normalised ("18", not "18.0000") so the select, which compares
    // strings, can display the number it sets.
    $taxRateOptions = app(\App\Services\Accounting\TaxCalculator::class)
        ->ratesInForce('purchase', now())
        ->map(fn ($rate) => [
            'value' => rtrim(rtrim(number_format((float) $rate->rate, 4, '.', ''), '0'), '.'),
            'label' => $rate->name.' ('.$rate->label().')',
        ])
        ->unique('value')
        ->values();

    // A saved document keeps its older rate selectable instead of snapping to
    // whatever is in force today.
    $knownTaxRates = $taxRateOptions->pluck('value')->map(fn ($rate) => (float) $rate)->all();
    $orphanTaxRates = collect($initialItems)
        ->map(fn ($item) => (float) ($item['tax_percent'] ?? 0))
        ->filter(fn ($percent) => $percent > 0 && ! in_array($percent, $knownTaxRates, true))
        ->unique()
        ->sort()
        ->values();
@endphp

<div
    x-data="supplierLineItems({
        currency: {{ \Illuminate\Support\Js::from($currency) }},
        products: {{ \Illuminate\Support\Js::from($productsMap) }},
        items: {{ \Illuminate\Support\Js::from($initialItems) }},
        taxRates: {{ \Illuminate\Support\Js::from($taxRateOptions) }},
    })"
>
    <div class="mb-3 flex items-center justify-between gap-3">
        <p class="text-sm font-semibold text-ink">Line items</p>
        <x-button type="button" size="sm" variant="secondary" icon="plus" x-on:click="addRow()">Add line</x-button>
    </div>

    {{-- One choice fills every line at once; each line can still be changed after. --}}
    <div class="mb-3 rounded-lg border border-line bg-surface-muted/40 p-3">
        <div class="mb-2.5 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-faint">Apply to all lines</p>
            <p class="text-xs text-ink-faint">Each line can still be changed on its own.</p>
        </div>
        <div class="grid items-end gap-3 sm:grid-cols-2 lg:max-w-xl">
            <div>
                <label class="field-label">Tax</label>
                <div class="flex items-start gap-2">
                    <select class="select-input flex-1" x-on:change="bulkTax = $event.target.value; if (bulkTax !== 'custom') applyTaxToAll(bulkTax)">
                        <option value="">Choose…</option>
                        <option value="0">No tax</option>
                        @foreach ($taxRateOptions as $option)
                            <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                        @endforeach
                        <option value="custom">Custom %…</option>
                    </select>
                    <input
                        x-show="bulkTax === 'custom'"
                        type="number" min="0" max="100" step="0.01"
                        class="input w-24" placeholder="Tax %" aria-label="Custom tax percent for all lines"
                        x-model.number="bulkTaxCustom"
                        x-on:input.debounce.300ms="applyTaxToAll($event.target.value, true)">
                </div>
            </div>
            <div>
                <label class="field-label">Discount %</label>
                <input type="number" min="0" max="100" step="0.01" class="input" placeholder="e.g. 10"
                    x-on:input.debounce.300ms="applyDiscountToAll($event.target.value)">
            </div>
        </div>
    </div>

    @include('components.partials.tax-rate-hint')

    <template x-if="items.length === 0">
        <p class="rounded-lg border border-dashed border-line px-4 py-6 text-center text-sm text-ink-faint">
            No line items yet. Click “Add line” to build this document.
        </p>
    </template>

    {{-- Minimum row width keeps every field readable; the wrapper scrolls
         horizontally on a narrow screen rather than crushing the columns. --}}
    <div class="document-form-scroll">
    <div class="document-form-inner space-y-2">
        <template x-for="(item, i) in items" :key="i">
            <div class="grid grid-cols-2 gap-2 rounded-lg border border-line bg-surface-muted/40 p-3 sm:grid-cols-7">
                <div class="col-span-2 sm:col-span-2">
                    <label class="field-label">Expense category</label>
                    {{-- The category this line is charged to on the profit and loss.
                         Each category is wired to a chart-of-accounts expense
                         account, so the ledger posts to the right place. --}}
                    <select :name="'items[' + i + '][expense_category_id]'" x-model="item.expense_category_id" class="select-input">
                        <option value="">Cost of goods sold (default)</option>
                        @foreach ($expenseCategories as $expenseCategory)
                            <option value="{{ $expenseCategory->id }}">{{ $expenseCategory->name }}{{ $expenseCategory->account ? ' ('.$expenseCategory->account->code.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-2 sm:col-span-2">
                    <label class="field-label">Product</label>
                    <select
                        :name="'items[' + i + '][product_id]'"
                        x-model="item.product_id"
                        x-on:change="onProductChange(i)"
                        class="select-input"
                    >
                        <option value="">Manual / none</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }}{{ $product->sku ? ' ('.$product->sku.')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-span-2 sm:col-span-2">
                    <label class="field-label">Description</label>
                    {{-- Textarea so a long description wraps within the column and
                         does not push qty and price off the row. --}}
                    <textarea rows="2" :name="'items[' + i + '][description]'" x-model="item.description" class="input break-all leading-snug" placeholder="Line description…"></textarea>
                </div>
                <div>
                    <label class="field-label">Qty</label>
                    <input type="number" step="any" min="0" :name="'items[' + i + '][qty]'" x-model="item.qty" class="input">
                </div>
                <div>
                    <label class="field-label">Unit price</label>
                    <input type="number" step="0.01" min="0" :name="'items[' + i + '][unit_price]'" x-model="item.unit_price" class="input">
                </div>
                <div>
                    <label class="field-label">Discount</label>
                    <select
                        x-model="item.discount_mode"
                        x-on:change="onDiscountModeChange(i)"
                        class="select-input"
                    >
                        <option value="percent">Percent</option>
                        <option value="amount">Fixed amount</option>
                    </select>
                    <div x-show="item.discount_mode === 'percent'">
                        <input type="number" step="0.01" min="0" max="100" :name="'items[' + i + '][discount_percent]'" x-model="item.discount_percent" class="input">
                    </div>
                    <div x-show="item.discount_mode === 'amount'">
                        <input type="number" step="0.01" min="0" :name="'items[' + i + '][discount_amount]'" x-model="item.discount_amount" class="input" placeholder="Fixed amount…">
                    </div>
                </div>
                <div>
                    <label class="field-label">Tax</label>
                    <select x-model="item.tax_choice" x-on:change="onTaxChoiceChange(i)" class="select-input">
                        <option value="0">No tax</option>
                        @foreach ($taxRateOptions as $option)
                            <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                        @endforeach
                        @foreach ($orphanTaxRates as $percent)
                            <option value="{{ $percent }}">{{ $percent }}% (not in force)</option>
                        @endforeach
                        <option value="custom">Custom %…</option>
                    </select>
                    <input
                        x-show="item.tax_choice === 'custom'"
                        type="number" min="0" max="100" step="0.01"
                        x-model.number="item.tax_percent"
                        class="input mt-1" placeholder="Tax %" aria-label="Custom tax percent">
                    <input type="hidden" :name="'items[' + i + '][tax_percent]'" :value="item.tax_percent">
                    <input type="hidden" :name="'items[' + i + '][tax_custom]'" :value="item.tax_choice === 'custom' ? 1 : 0">
                </div>
                <div>
                    <label class="field-label">Net</label>
                    <p class="flex h-9 items-center text-sm font-medium text-ink" x-text="money(lineNet(i))"></p>
                </div>
                <div class="col-span-2 flex items-start justify-end pt-6 sm:col-span-7">
                    <button type="button" x-on:click="removeRow(i)" class="btn-ghost btn-icon btn-sm text-rose-500 dark:text-rose-400" title="Remove">
                        <x-icon name="trash" class="size-4" />
                    </button>
                </div>
            </div>
        </template>
    </div>
    </div>

    <div class="mt-4 flex justify-end">
        <div class="w-full max-w-xs space-y-1.5 rounded-lg border border-line bg-surface-muted/40 px-4 py-3 text-sm">
            <div class="flex justify-between text-ink-soft">
                <span>Subtotal</span>
                <span x-text="money(subtotal())"></span>
            </div>
            <div class="flex justify-between text-emerald-600 dark:text-emerald-400" x-show="discountTotal() > 0">
                <span>Discount</span>
                <span x-text="'-' + money(discountTotal())"></span>
            </div>
            <div class="flex justify-between text-ink-soft">
                <span>Tax</span>
                <span x-text="money(tax())"></span>
            </div>
            <div class="flex justify-between border-t border-line pt-1.5 font-semibold text-ink">
                <span>Total</span>
                <span x-text="money(total())"></span>
            </div>
        </div>
    </div>

    @error('items')
        <p class="mt-1.5 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
    @enderror
</div>
