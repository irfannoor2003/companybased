<x-settings-layout page-title="Add Business">
    <x-page-header title="Add Business" description="Start a new business — typically a new fiscal year. Add it blank, or seed it with the balances of the previous year." icon="plus" />

    @if (session('success'))
        <div class="mt-6">
            <x-alert type="success" title="Business added">{{ session('success') }}</x-alert>
        </div>
    @endif

    <div class="mt-6">
        <x-card title="New business" description="A new business gets its own fiscal calendar: twelve open periods, one per month of the year it starts in. Choose whether the new business starts blank or picks up where the previous year left off.">
            <form method="POST" action="{{ route('settings.add-business.store') }}" class="space-y-6">
                @csrf
                @method('POST')

                <x-input type="text" name="business_name" label="Business name" placeholder="e.g. Acme Trading (2027)" />

                <div>
                    <x-select name="mode" label="Starting mode" required>
                        <option value="blank" @selected(old('mode') === 'blank' || old('mode') === null)>Blank — no opening balances</option>
                        <option value="copy" @selected(old('mode') === 'copy')>Copy balances from previous year</option>
                    </x-select>
                    <p class="mt-1.5 text-xs text-ink-faint">Blank keeps every account at zero. Copy carries the closing balances of the previous year into the new business's opening balances — customers and suppliers owe what they owed, without any of the documents from the old year being carried over.</p>
                </div>

                <x-input type="date" name="source_date" :required="false" value="{{ old('source_date') }}" hint="Defaults to the previous year's closing date when copying." />

                <div class="flex justify-end">
                    <x-button type="submit" icon="check">Add business</x-button>
                </div>
            </form>
        </x-card>
    </div>
</x-settings-layout>
