<x-settings-layout page-title="New Fiscal Year">
    <x-page-header title="New Fiscal Year" description="Create a new year (e.g. 2027) with twelve open periods. Optionally copy closing balances from the previous year as opening balances." icon="calendar">
        <x-slot name="actions">
            <a href="{{ route('settings.fiscal_years.index') }}" class="x-button variant="ghost">Back</a>
        </x-slot>
    </x-page-header>

    <div class="mt-6 max-w-xl">
        <x-card title="New fiscal year" description="The new year gets its own set of open periods. Choose blank to start every account at zero, or copy to carry forward closing balances from the previous year.">
            <form method="POST" action="{{ route('settings.fiscal_years.store') }}" class="space-y-6">
                @csrf

                <x-input type="text" name="name" label="Year" placeholder="e.g. 2027" required />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input type="date" name="start_date" label="Start date" required />
                    <x-input type="date" name="end_date" label="End date" required />
                </div>

                <div>
                    <label class="label">Starting balances</label>
                    <div class="mt-1.5 space-y-3">
                        <label class="block cursor-pointer select-none">
                            <input type="radio" name="mode" value="blank" checked class="form-radio" />
                            <span class="ml-2 text-sm text-ink">Blank — every account starts at zero</span>
                        </label>
                        <label class="block cursor-pointer select-none">
                            <input type="radio" name="mode" value="copy" class="form-radio" />
                            <span class="ml-2 text-sm text-ink">Copy balances from previous year</span>
                        </label>

                        <div id="copy-year-field" class="ml-8 mt-2 pl-4 border-l border-line space-y-2">
                            <x-select name="source_year_id" label="Source year">
                                @foreach (\App\Models\FiscalYear::query()->where('is_closed', false)->orderByDesc('end_date')->get() as $sourceYear)
                                    <option value="{{ $sourceYear->id }}">{{ $sourceYear->name }} ({{ $sourceYear->start_date?->format('d M Y') }} – {{ $sourceYear->end_date?->format('d M Y') }})</option>
                                @endforeach
                            </x-select>
                            <p class="mt-1 text-xs text-ink-faint">Customers, suppliers and bank accounts close at their year-end balance. That becomes the new year's opening balance — no documents or history cross over.</p>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-button type="submit" icon="check">Create fiscal year</x-button>
                </div>
            </form>
        </x-card>
    </div>

    <script>
        document.querySelectorAll('input[name="mode"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                document.getElementById('copy-year-field').style.display = this.value === 'copy' ? 'block' : 'none';
            });
        });
        // Initial state
        document.getElementById('copy-year-field').style.display = 'none';
    </script>
</x-settings-layout>
