@php
    $presentation = trim($__env->yieldContent('layout'));
    $landing = $presentation === 'landing';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'ZanevSpace') · ZanevSpace</title>
    @yield('meta')
    <x-brand-icons />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @class(['nova-shell' => ! $landing && $presentation !== 'identity', 'z-guest' => ! auth()->check()])>
    <template id="zs-form-error-icon"
        data-required="{{ __('feedback.client_required') }}" data-email="{{ __('feedback.email_format') }}"
        data-invalid="{{ __('feedback.client_invalid') }}"><x-validation-icon /></template>
    <template id="zs-native-feedback">
        <div class="zs-issues" role="alert" tabindex="-1" data-form-feedback>
            <x-validation-icon />
            <div><p>{{ __('feedback.review') }}</p><ul></ul></div>
        </div>
    </template>
    <a class="skip" href="#main">{{ __('ui.skip') }}</a>
    <div id="app">
    @if($landing)
        @yield('content')
    @elseif($presentation === 'identity')
        @yield('identity')
    @else
        {{-- El estado de la cuenta decide qué controles se renderizan. Las rutas siguen verificando sus permisos. --}}
        @php
            $account = auth()->user();
            $ready = $account?->status === \App\Enums\AccountStatus::Active && $account->hasVerifiedEmail();
            $alertPreferences = app(\App\Services\AlertPreferences::class);
            $hasInbox = $ready && $alertPreferences->available();
            $inboxUnread = $hasInbox ? ($inboxUnread ?? $alertPreferences->unreadCount($account)) : 0;
        @endphp
        @auth
            <button type="button" class="z-shade" data-close-menu tabindex="-1" aria-label="{{ __('v2.menu_close') }}"></button>
            <aside class="z-side" id="workspace-menu">
                <div class="z-brand">
                    <x-brand-logo context="sidebar" />
                    <button class="z-button z-mob" type="button" data-close-menu aria-label="{{ __('v2.menu_close') }}">
                        <x-ui-icon name="close" :size="19" />
                    </button>
                </div>
                <x-site-nav :account="$account" :ready="$ready" :has-inbox="$hasInbox" :inbox-unread="$inboxUnread" />

                @php($initials = collect(preg_split('/\s+/u', trim($account->name)))->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join(''))
                <button class="z-user" type="button" data-shell-account aria-controls="workspace-account"
                    aria-expanded="false" aria-label="{{ __('v2.account_menu') }}">
                    <span class="z-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="z-user-name"><b>{{ $account->name }}</b><small>{{ $account->rank->name }}</small></span>
                    <x-ui-icon name="chevrons-up-down" :size="16" />
                </button>
                <div class="z-pop account" id="workspace-account" hidden>
                    <div class="z-account-language">
                        <span>{{ __('ui.language') }}</span><x-locale-selector id="account-locale" class="z-seg" />
                    </div>
                    @if ($ready)
                        <a class="z-opt" href="{{ route('profile.edit') }}"><x-ui-icon name="circle-user-round" /><span>{{ __('v2.profile') }}</span></a>
                    @endif
                    <a class="z-opt" href="{{ route('home') }}"><x-ui-icon name="home" /><span>{{ __('v2.homepage') }}</span></a>
                    <form id="logout" action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button class="z-opt" type="submit"><x-ui-icon name="logout" /><span>{{ __('ui.logout') }}</span></button>
                    </form>
                </div>

                @if ($ready)
                    <x-nova-dialog id="shortcuts" :title="__('v2.help_shortcuts')">
                        @foreach (['v2.search_heading'=>'Ctrl / ⌘ + K','subscriptions.create'=>'Alt + N','ui.calendar'=>'Alt + C','v2.close'=>'Esc'] as $label => $key)
                            <div class="stat"><span>{{ __($label) }}</span><kbd>{{ $key }}</kbd></div>
                        @endforeach
                    </x-nova-dialog>
                @endif
            </aside>
            @if ($ready)
                <x-nova-dialog id="search-dialog" :title="__('v2.search_heading')" :close-first="false">
                    <form action="{{ route('search.index') }}" class="z-find" data-quick>
                        <x-ui-icon name="search" />
                        <input autofocus type="search" name="q" maxlength="120" enterkeyhint="search"
                            placeholder="{{ __('v2.quick_hint') }}" aria-label="{{ __('catalog.search') }}">
                    </form>
                    <p class="sr-only" role="status" data-quick-status
                        data-results="{{ __('v2.quick_results', ['count'=>':count']) }}"
                        data-loading="{{ __('v2.quick_loading') }}"
                        data-empty="{{ __('v2.no_results') }}"></p>
                    <div class="z-results" data-quick-results></div>
                    <p class="z-result-message" data-quick-error hidden>{{ __('v2.quick_error') }}</p>
                </x-nova-dialog>
            @endif
        @endauth
        <div class="z-frame">
            <header class="z-top">
                <div class="z-top-inner">
                    @auth
                        <button class="z-button z-toggle menu-toggle" type="button" aria-controls="workspace-menu"
                            aria-expanded="false" aria-label="{{ __('v2.menu_toggle') }}" title="{{ __('v2.menu_toggle') }}">
                            <x-ui-icon name="panel-left" :size="20" />
                        </button>
                    @endauth
                    <div @class(['z-mob' => $account !== null])><x-brand-logo :context="$account ? 'sidebar' : 'compact'" /></div>
                    @if ($ready)
                        <button type="button" class="z-search" data-workspace-search data-dialog="search-dialog" aria-haspopup="dialog" aria-controls="search-dialog" aria-label="{{ __('v2.search_heading') }}">
                            <x-ui-icon name="search" :size="17" /><span>{{ __('v2.search_workspace') }}</span><kbd data-quick-key>Ctrl K</kbd>
                        </button>
                    @endif
                    <div class="z-spacer"></div>
                    @if ($ready)
                        <a href="{{ route('calendar') }}" class="z-cal" data-shell-calendar aria-label="{{ __('ui.calendar') }}">
                            <x-ui-icon name="calendar-days" :size="17" />
                            @php($today = now($account->timezone)->locale(app()->getLocale()))
                            <time datetime="{{ $today->toDateString() }}" data-user-zone="{{ $account->timezone }}">{{ $today->isoFormat('ddd, D MMM YYYY') }}</time>
                        </a>
                        <div class="z-line" aria-hidden="true"></div>
                    @endif
                    <x-locale-selector :class="$account ? 'z-seg z-top-language' : 'z-seg z-public-language'" />
                    @if ($hasInbox)
                        <x-inbox-menu class="z-button z-bell" :account="$account" :unread="$inboxUnread" />
                    @endif
                </div>
            </header>
            <main id="main" tabindex="-1">
                <x-page-feedback />
                @yield('content')
            </main>
            <footer class="z-footer">
                <span>ZanevSpace {{ now()->year }}</span>
                <a href="{{ route('catalog.trademarks') }}">{{ __('v2.trademark_notice') }}</a>
                <a href="{{ route('catalog.credits') }}">{{ __('fintech.credits') }}</a>
                <a href="{{ route('home') }}">{{ __('v2.homepage') }}</a>
                @if ($ready && Gate::allows('manage-ranks'))
                    <a href="{{ route('reference.index') }}">{{ __('nova-public.gallery_title') }} <x-ui-icon name="arrow-up-right" :size="14" /></a>
                @endif
            </footer>
        </div>
    @endif
    </div>
</body>
</html>
