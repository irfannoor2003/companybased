<div class="border-t border-line pt-5">
    <h3 class="text-sm font-semibold text-ink">Opening balance</h3>
    <p class="mt-1 text-xs text-ink-soft">
        What this supplier already owed you — or had already paid you — before their first purchase document existed in this system.
        Leave it at 0 for a genuinely new supplier. This amount is added to their balance and is included in every figure from then on.
    </p>

    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-input
            name="opening_balance"
            label="Amount"
            type="number"
            step="0.01"
            min="0"
            inputmode="decimal"
            value="{{ old('opening_balance', $supplier?->opening_balance != 0 ? abs((float) $supplier->opening_balance) : 0) }}"
        />

        @php
            $direction = old('opening_balance_direction', $supplier?->opening_balance != 0 ? ($supplier->opening_balance < 0 ? 'credit' : 'debit') : '');
        @endphp
        <x-select name="opening_balance_direction" label="Direction">
            <option value="" @selected($direction === '' || $direction === null)>— None (no opening balance)</option>
            <option value="debit" @selected($direction === 'debit')>+ Owed</option>
            <option value="credit" @selected($direction === 'credit')>− In credit with supplier</option>
        </x-select>

        <x-input
            name="opening_balance_date"
            label="As at"
            type="date"
            value="{{ old('opening_balance_date', $supplier?->opening_balance_date?->toDateString()) }}"
        />
    </div>

    <div class="mt-3 rounded-lg border border-line bg-surface-muted/40 p-3 text-xs text-ink-soft">
        <p class="font-medium text-ink">How to read the two directions</p>
        <ul class="mt-1.5 space-y-1 pl-4">
            <li class="list-disc">
                <span class="font-medium text-ink">+ Owed</span> — the business already owed this much to the supplier before it started
                buying from them. It increases what the supplier balance is.
            </li>
            <li class="list-disc">
                <span class="font-medium text-ink">− In credit with supplier</span> — the supplier had already paid / the business held a
                credit, which reduces what is owed.
            </li>
        </ul>
    </div>
</div>
