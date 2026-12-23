@props(['hasInbox' => false, 'inboxUnread' => 0])
@php
    $account = auth()->user();
    $ready = $account?->status === \App\Enums\AccountStatus::Active && $account->hasVerifiedEmail();
    $items = $ready ? [
        ['dashboard', 'dashboard', __('ui.overview')],
        ['subscriptions.index', 'subscriptions', __('ui.subscriptions')],
        ['calendar', 'calendar', __('ui.calendar')],
        ['catalog.index', 'catalog', __('fintech.catalog')],
        ['inbox.index', 'bell', __('v2.inbox')],

    ] : ($account ? [['account.status', 'profile', __('account.status')]] : []);
@endphp
<nav id="site-nav" aria-label="{{ __('ui.navigation') }}">
    <small>{{ __('v2.workspace') }}</small>
    @foreach ($items as [$destination, $icon, $label])
        @if (Route::has($destination) && ($destination !== 'inbox.index' || $hasInbox))
            <a href="{{ route($destination) }}" @if(request()->routeIs($destination, $destination === 'subscriptions.index' ? 'subscriptions.*' : $destination)) aria-current="page" @endif>
                <x-ui-icon :name="$icon" />{{ $label }}
                @if($destination === 'subscriptions.index')<span class="badge">{{ \App\Models\Subscription::ownedBy($account)->where('status','active')->count() }}</span>@endif
                @if($destination === 'inbox.index' && $inboxUnread > 0)<span class="badge">{{ $inboxUnread }}</span>@endif
            </a>
        @endif
    @endforeach

    @if ($ready && (Gate::allows('manage-users') || Gate::allows('manage-catalog') || Gate::allows('manage-ranks')))
        <small>{{ __('ui.admin') }}</small>
        @foreach ([['manage-users', 'admin.overview', 'shield', __('fintech.panel')], ['manage-users', 'admin.users.index', 'people', __('fintech.users')], ['manage-catalog', 'admin.services.index', 'shapes', __('fintech.brands')]] as [$ability, $destination, $icon, $label])
            @can($ability)
                <a href="{{ route($destination) }}" @if(request()->routeIs($destination)) aria-current="page" @endif><x-ui-icon :name="$icon" />{{ $label }}</a>
            @endcan
        @endforeach
    @endif
</nav>
