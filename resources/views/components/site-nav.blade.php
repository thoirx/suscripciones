{{-- Nota de aprendizaje. Construye enlaces internos a los módulos permitidos para la sesión. --}}
{{-- Las rutas del menú reflejan las mismas capacidades que exige el servidor en cada destino. --}}
@props(['account', 'ready' => false, 'hasInbox' => false, 'inboxUnread' => 0])
@php
    $items = $ready ? [
        ['dashboard', 'layout-dashboard', 'ui.overview', '#59efc2', 'dashboard', null],
        ['subscriptions.index', 'layers', 'ui.subscriptions', '#72aaff', 'subscriptions.*', \App\Models\Subscription::ownedBy($account)->unarchived()->count()],
        ['calendar', 'calendar-days', 'ui.calendar', '#b19aff', 'calendar', null],
        ['catalog.index', 'layout-grid', 'fintech.catalog', '#ffb573', 'catalog.index', null],
        ['analytics', 'activity', 'budgets.analytics', '#59efc2', 'analytics', null],
    ] : [['account.status', 'user-check', 'account.status', '#86dda0', 'account.status', null]];
    if ($hasInbox) {
        $items[] = ['inbox.index', 'bell', 'v2.inbox', '#f5c76a', 'inbox.index', $inboxUnread];
    }
    $mainAdmin = $ready && Gate::allows('manage-users');
    $hasMonitor = $ready && Gate::allows('view-monitor');
    $more = $ready ? array_filter([
        Gate::allows('manage-catalog') ? ['admin.services.index', 'shapes', 'fintech.brands', '#f294d1', 'admin.services.*', null] : null,
        Gate::allows('manage-ranks') ? ['admin.permissions.index', 'shield-check', 'v2.permissions', '#8b95ff', 'admin.permissions.*', null] : null,
        Gate::allows('view-audit') ? ['admin.audit.index', 'scroll-text', 'admin_audit.title', '#ffbf86', 'admin.audit.*', null] : null,
        Gate::allows('operate-jobs') ? ['admin.operations.index', 'workflow', 'operations.title', '#66d5ff', 'admin.operations.*', null] : null,
        Gate::allows('manage-global-settings') ? ['admin.settings.index', 'settings-2', 'admin_settings.title', '#c0aaff', 'admin.settings.*', null] : null,
    ]) : [];
    $expanded = ($hasMonitor && request()->routeIs('admin.monitor.*'))
        || collect($more)->contains(fn (array $item) => request()->routeIs($item[4]));
@endphp
<nav id="site-nav" class="z-links" aria-label="{{ __('ui.navigation') }}">
    <div class="z-nav-head">{{ __('v2.workspace') }}</div>
    @foreach ($items as $item)
        <x-workspace-link :item="$item" />
    @endforeach
    @if ($mainAdmin || $hasMonitor || $more)
        <div class="z-nav-head">{{ __('ui.admin') }}</div>
        @if ($mainAdmin)
            <x-workspace-link :item="['admin.overview', 'gauge', 'fintech.panel', '#ff8394', 'admin.overview', null]" />
        @endif
        @if ($hasMonitor)
            <x-workspace-link :item="['admin.monitor.index', 'activity', 'monitor.navigation', '#52dfb6', 'admin.monitor.*', null]" />
        @endif
        @if ($mainAdmin)
            <x-workspace-link :item="['admin.users.index', 'users', 'fintech.users', '#67d8f5', 'admin.users.*', null]" />
        @endif
        @if ($more)
            <div id="z-extra" @if (!$expanded) hidden @else data-active-module @endif>
                @foreach ($more as $item)
                    <x-workspace-link :item="$item" />
                @endforeach
            </div>
            <button type="button" class="z-link z-more" data-shell-modules
                aria-controls="z-extra" aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                title="{{ __('v2.modules') }}" aria-label="{{ __('v2.modules') }}">
                <x-ui-icon name="chevron-down" />
                <span data-more>{{ __('v2.more_modules') }}</span><span data-less>{{ __('v2.less_modules') }}</span>
            </button>
        @endif
    @endif
    @if ($ready)
        <div class="z-lower">
            <x-workspace-link :item="['profile.edit', 'circle-user-round', 'v2.profile', '#86dda0', 'profile.*', null]" />
            <button type="button" class="z-link" style="--ic:#beadfc" data-dialog="shortcuts"
                title="{{ __('v2.help_shortcuts') }}" aria-label="{{ __('v2.help_shortcuts') }}">
                <x-ui-icon name="circle-help" /><span>{{ __('v2.help_shortcuts') }}</span>
            </button>
        </div>
    @endif
</nav>
