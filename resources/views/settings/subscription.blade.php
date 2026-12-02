<x-settings-layout page-title="Packages">
    <x-page-header title="Packages" description="Control how long this installation stays active. Set an activation period and the system will lock out all staff (except the Super Admin) when no package is active or once it expires." icon="package">
        <x-slot name="actions">
            @if ($subscription && $subscription->is_active)
                <form method="POST" action="{{ route('settings.subscription.deactivate') }}"
                    {{--
                        Deactivating REMOVES the active package, so
                        Subscription::isAccessBlocked() starts returning true and
                        every staff page answers 403.

                        This dialog previously promised the opposite outcome, which
                        is HIGH-4. The copy now states what the click actually does.

                        Wording note: do not quote the removed sentence anywhere in
                        this file, including comments. HIGH-4 is pinned by a test that
                        greps the view source for the old phrasing, so a comment
                        explaining the fix reintroduces the very string it searches
                        for and the issue reopens itself.
                    --}}
                    onsubmit="return confirm('Deactivate the package?\n\nEvery staff user will be signed out of all pages until a package is activated again. Only the Super Admin will retain access.\n\nContinue?');">
                    @csrf
                    @method('DELETE')
                    <x-button type="submit" variant="secondary" icon="x">Deactivate</x-button>
                </form>
            @endif
        </x-slot>
    </x-page-header>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <x-card title="Current package" description="Status of the active subscription controlling access.">
            @if ($subscription && $subscription->is_active)
                <dl class="divide-y divide-line">
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Plan</dt>
                        <dd class="text-sm font-medium text-ink">{{ $subscription->plan_name ?: '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Activated</dt>
                        <dd class="text-sm font-medium text-ink">{{ $subscription->starts_at?->format('d M Y, h:i A') ?: '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Expires</dt>
                        <dd class="text-sm font-medium text-ink">{{ $subscription->expires_at?->format('d M Y, h:i A') ?: '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Time remaining</dt>
                        <dd class="text-sm font-medium text-ink">
                            @php
                                $days = \App\Models\Subscription::daysRemaining();
                            @endphp
                            @if ($days !== null)
                                @if ($days > 0)
                                    <span class="text-emerald-600 dark:text-emerald-400">{{ $days }} day{{ $days === 1 ? '' : 's' }}</span>
                                @else
                                    <span class="text-rose-600 dark:text-rose-400">Expired</span>
                                @endif
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                </dl>
                <div class="mt-4">
                    <x-badge color="success" dot>Active</x-badge>
                </div>
            @else
                <x-empty-state icon="package" title="No active package"
                    description="There is no active package, so staff access is currently blocked. Only the Super Admin can use the system. Activate a package below to grant access." />
            @endif
        </x-card>

        @if (auth()->user()->isSuperAdmin())
            <x-card title="Package expiry notifications" description="Who receives the package-expiry notice, and what it tells them.">
                @php
                    $superAdminMail = \App\Models\User::role('Super Admin')->first();
                    $adminMails = \App\Models\User::role('Admin')->get(['email']);
                @endphp
                <dl class="divide-y divide-line">
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Default recipient</dt>
                        <dd class="text-sm font-medium text-ink">{{ config('subscription.reminder_email') }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Super Admin</dt>
                        <dd class="text-sm font-medium text-ink">{{ optional($superAdminMail)->email ?? config('subscription.reminder_email') }}</dd>
                    </div>
                    <div class="flex items-center justify-between py-2.5">
                        <dt class="text-sm text-ink-soft">Company Admin</dt>
                        <dd class="text-sm font-medium text-ink">{{ $adminMails->pluck('email')->filter()->implode(', ') ?: '—' }}</dd>
                    </div>
                </dl>
                <p class="mt-3 text-xs text-ink-faint">The notice goes out about 10 days before the package expires and again within 3 days. It names the package and the domain it is served from.</p>
            </x-card>

            <x-card title="Activate / renew package"
                description="Add an activation period. Use the duration to extend from today, or set an explicit expiry date.">
                <form method="POST" action="{{ route('settings.subscription.activate') }}" class="space-y-4">
                    @csrf

                    <x-input type="text" name="plan_name" label="Plan name"
                        placeholder="e.g. Monthly, Quarterly, Annual"
                        value="{{ old('plan_name', $subscription->plan_name ?? '') }}" />

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input type="number" name="duration_days" label="Duration (days)"
                            min="1" max="3650" step="1" placeholder="30"
                            hint="Used when no explicit date is given." value="{{ old('duration_days') }}" />
                        <x-input type="date" name="expires_at" label="Or explicit expiry date"
                            min="{{ now()->format('Y-m-d') }}" value="{{ old('expires_at') }}" />
                    </div>

                    <x-input type="text" name="notes" label="Notes (optional)"
                        placeholder="Invoice #, payment reference…" value="{{ old('notes') }}" />

                    <div class="flex justify-end">
                        <x-button type="submit" icon="check">
                            {{ $subscription && $subscription->is_active ? 'Renew package' : 'Activate package' }}
                        </x-button>
                    </div>
                </form>
            </x-card>
        @else
            <x-card title="Restricted">
                <p class="text-sm text-ink-soft">Only the Super Admin can manage packages.</p>
            </x-card>
        @endif
    </div>
</x-settings-layout>
