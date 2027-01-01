<x-app-layout :pageTitle="'Edit salary structure'">
    <x-slot name="header">
        <x-page-header title="Edit salary structure" :description="$structure->employee?->fullName()" icon="tag" />
    </x-slot>

    @include('employees._tabs')

    <div class="mt-6 max-w-3xl">
        <x-card>
            <form method="POST" action="{{ route('employees.salary_structures.update', $structure) }}" class="space-y-5">
                @csrf
                @method('PUT')

                <x-select name="employee_id" label="Employee" required :error="$errors->first('employee_id')">
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected(old('employee_id', $structure->employee_id) == $employee->id)>{{ $employee->fullName() }}</option>
                    @endforeach
                </x-select>

                <x-input name="effective_from" label="Effective from" type="date" required value="{{ old('effective_from', $structure->effective_from?->format('Y-m-d')) }}" :error="$errors->first('effective_from')" />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input name="basic_salary" label="Basic salary" type="number" step="0.01" min="0" required placeholder="0.00" value="{{ old('basic_salary', $structure->basic_salary) }}" :error="$errors->first('basic_salary')" />
                    <x-input name="housing_allowance" label="Housing allowance" type="number" step="0.01" min="0" placeholder="0.00" value="{{ old('housing_allowance', $structure->housing_allowance) }}" :error="$errors->first('housing_allowance')" />
                    <x-input name="transport_allowance" label="Transport allowance" type="number" step="0.01" min="0" placeholder="0.00" value="{{ old('transport_allowance', $structure->transport_allowance) }}" :error="$errors->first('transport_allowance')" />
                    <x-input name="other_allowance" label="Other allowance" type="number" step="0.01" min="0" placeholder="0.00" value="{{ old('other_allowance', $structure->other_allowance) }}" :error="$errors->first('other_allowance')" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input name="working_days" label="Working days per month" type="number" min="1" max="31" value="{{ old('working_days', $structure->working_days ?: 30) }}" hint="Basis for the per-day rate (basic ÷ days)." :error="$errors->first('working_days')" />
                    <x-input name="hours_per_day" label="Hours per day" type="number" step="0.01" min="0.01" max="24" value="{{ old('hours_per_day', $structure->hours_per_day ?: 8) }}" hint="Basis for the per-hour rate." :error="$errors->first('hours_per_day')" />
                    <x-input name="overtime_multiplier" label="Overtime multiplier" type="number" step="0.0001" min="0" value="{{ old('overtime_multiplier', $structure->overtime_multiplier ?: 1.5094) }}" hint="Overtime hour = per-hour rate × this." :error="$errors->first('overtime_multiplier')" />
                    <div class="flex items-center gap-2 pt-6">
                        <input type="hidden" name="compute_overtime" value="0">
                        <input id="compute_overtime" type="checkbox" name="compute_overtime" value="1" @checked(old('compute_overtime', $structure->compute_overtime)) class="size-4 rounded border-line accent-primary">
                        <label for="compute_overtime" class="text-sm text-ink">Compute overtime / undertime from attendance</label>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input name="advance_installment" label="Advance instalment (monthly)" type="number" step="0.01" min="0" placeholder="0.00" value="{{ old('advance_installment', $structure->advance_installment) }}" hint="Recovered from each payslip." :error="$errors->first('advance_installment')" />
                    <x-input name="advance_balance" label="Advance balance outstanding" type="number" step="0.01" min="0" placeholder="0.00" value="{{ old('advance_balance', $structure->advance_balance) }}" :error="$errors->first('advance_balance')" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input name="statutory_tax_percent" label="Tax withholding (%)" type="number" step="0.0001" min="0" max="100" placeholder="0.0000" value="{{ old('statutory_tax_percent', $structure->statutory_tax_percent) }}" hint="Withheld from gross on each payslip." :error="$errors->first('statutory_tax_percent')" />
                    <x-input name="statutory_social_percent" label="Social security (%)" type="number" step="0.0001" min="0" max="100" placeholder="0.0000" value="{{ old('statutory_social_percent', $structure->statutory_social_percent) }}" hint="Withheld from gross on each payslip." :error="$errors->first('statutory_social_percent')" />
                </div>

                <x-textarea name="notes" label="Notes">{{ old('notes', $structure->notes) }}</x-textarea>

                <div class="flex items-center gap-2 pt-1">
                    <x-button type="submit" icon="save">Save changes</x-button>
                    <x-button href="{{ route('employees.salary_structures.index') }}" variant="secondary">Cancel</x-button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>