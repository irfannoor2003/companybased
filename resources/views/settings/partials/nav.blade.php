@php
    $tabs = [
        ['label' => 'Company Profile', 'route' => 'settings.company', 'icon' => 'company', 'permission' => 'settings.company.view'],
        ['label' => 'Currencies', 'route' => 'settings.currencies', 'icon' => 'money', 'permission' => 'settings.currencies.view'],
        ['label' => 'Modules', 'route' => 'settings.modules', 'icon' => 'modules', 'permission' => 'settings.modules.view'],
        // Super Admin personalises its own dashboard at /dashboard/customize and is
        // barred from the per-role defaults, so the tab is hidden for that role.
        ['label' => 'Dashboards', 'route' => 'settings.dashboards.index', 'icon' => 'dashboard', 'permission' => 'settings.dashboard.view', 'hide_for_super_admin' => true],
        ['label' => 'Notification Rules', 'route' => 'settings.notification-rules', 'icon' => 'bell', 'permission' => 'settings.notifications.view'],
        ['label' => 'Templates', 'route' => 'settings.templates.index', 'icon' => 'document', 'permission' => 'settings.templates.view'],
        ['label' => 'Discount Rules', 'route' => 'settings.discount-rules.index', 'icon' => 'discount', 'permission' => 'settings.discount_rules.view'],
        ['label' => 'Users', 'route' => 'settings.users.index', 'icon' => 'users', 'permission' => 'settings.users.view'],
        ['label' => 'Roles & Permissions', 'route' => 'settings.roles.index', 'icon' => 'roles', 'permission' => 'settings.roles.view'],
        ['label' => 'Backup & Restore', 'route' => 'settings.backups', 'icon' => 'database', 'permission' => 'settings.backup.view'],
        ['label' => 'Audit Log', 'route' => 'settings.audit-log', 'icon' => 'audit', 'permission' => 'settings.audit.view'],
        ['label' => 'Mail Server', 'route' => 'settings.mail', 'icon' => 'mail', 'permission' => 'settings.mail.view'],
        ['label' => 'Packages', 'route' => 'settings.subscription', 'icon' => 'package', 'permission' => 'settings.subscription.view'],
        ['label' => 'Fiscal Years', 'route' => 'settings.fiscal_years.index', 'icon' => 'calendar', 'permission' => 'settings.fiscal_years.view'],
        ['label' => 'Add Business', 'route' => 'settings.add-business', 'icon' => 'plus', 'permission' => 'settings.company.manage'],
    ];
    $isSuperAdmin = auth()->user()->isSuperAdmin();
    $visibleTabs = array_values(array_filter($tabs, fn ($t) => auth()->user()->can($t['permission'])
        && ! ($isSuperAdmin && ($t['hide_for_super_admin'] ?? false))));
@endphp

@if (count($visibleTabs) > 1)
    <div class="mb-6 overflow-x-auto">
        <nav class="flex min-w-max items-center gap-1 rounded-xl border border-line bg-surface p-1 no-scrollbar">
            @foreach ($visibleTabs as $tab)
                <a
                    href="{{ route($tab['route']) }}"
                    class="{{ request()->routeIs($tab['route']) || request()->routeIs($tab['route'].'*') ? 'bg-primary/10 text-primary-ink' : 'text-ink-soft hover:bg-surface-muted hover:text-ink' }} flex items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors"
                >
                    <x-icon :name="$tab['icon']" class="size-4" />
                    {{ $tab['label'] }}
                </a>
            @endforeach
        </nav>
    </div>
@endif
