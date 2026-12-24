@php($presentation = trim($__env->yieldContent('layout')))
@php($landing = $presentation === 'landing')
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
<body>
    <template id="zs-form-error-icon"
        data-required="{{ __('feedback.client_required') }}" data-email="{{ __('feedback.email_format') }}"
        data-invalid="{{ __('feedback.client_invalid') }}"><x-validation-icon /></template>
    <a class="skip" href="#main">{{ __('ui.skip') }}</a>
    <div id="app">
    @if($landing)
        @yield('content')
    @elseif($presentation === 'identity')
        @yield('identity')
    @else
        @php($alertPreferences = app(\App\Services\AlertPreferences::class))
        @php($hasInbox = auth()->check() && $alertPreferences->available())
        @php($inboxUnread = $hasInbox ? $alertPreferences->inbox(auth()->user())->whereNull('alert_deliveries.read_at')->count() : 0)
        <div class="scrim" data-close-menu aria-hidden="true"></div>
        <aside class="sidebar" id="workspace-menu">
            <div class="brandzone">
                <x-brand-logo context="sidebar" />
                <button class="bt ib onlyMobile" type="button" data-close-menu aria-label="{{ __('v2.close') }}">
                    <x-ui-icon name="close" :size="17" />
                </button>
            </div>
                <x-site-nav :has-inbox="$hasInbox" :inbox-unread="$inboxUnread" />
                @auth
                    @php($initials = collect(preg_split('/\s+/u',trim(auth()->user()->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->join(''))
                    <div class="bottom">
                        @if(auth()->user()->status === \App\Enums\AccountStatus::Active && auth()->user()->hasVerifiedEmail())
                            <nav>
                                <a href="{{ route('profile.edit') }}" @if(request()->routeIs('profile.edit')) aria-current="page" @endif><x-ui-icon name="profile"/>{{ __('v2.profile') }}</a>
                                <a href="{{ route('catalog.credits') }}" @if(request()->routeIs('catalog.credits')) aria-current="page" @endif><x-ui-icon name="panels-top-left" />{{ __('fintech.credits') }}</a>
                                <button type="button" data-dialog="shortcuts"><x-ui-icon name="help"/>{{ __('v2.help') }}</button>
                            </nav>
                            <dialog id="shortcuts" class="m-auto" aria-labelledby="help-title">
                                <header class="cardhead"><h2 id="help-title">{{ __('v2.help') }}</h2><form method="dialog"><button class="bt ib" autofocus aria-label="{{ __('v2.close') }}"><x-ui-icon name="close"/></button></form></header>
                                @foreach(['v2.search_heading'=>'Ctrl / ⌘ + K','v2.close'=>'Esc','subscriptions.create'=>'Alt + N'] as $label=>$key)
                                    <div class="stat"><span>{{ __($label) }}</span><kbd>{{ $key }}</kbd></div>
                                @endforeach
                            </dialog>
                        @endif
                        <div class="profile">
                            <a href="{{ route('profile.edit') }}">
                            <span class="ava" aria-hidden="true">{{ $initials }}</span>
                            <div><b>{{ auth()->user()->name }}</b><span>{{ auth()->user()->rank->name }}</span></div></a>
                            <button class="bt ib" form="logout" type="submit" aria-label="{{ __('ui.logout') }}"><x-ui-icon name="logout" :size="17"/></button>
                        </div>
                    </div>
                @endauth
        </aside>
        @auth
            <form hidden action="{{ route('logout') }}" method="POST" id="logout" class="logout-form">@csrf</form>
            <dialog id="search-dialog" aria-label="{{ __('v2.search_heading') }}">
                <div class="cardhead"><h2>{{ __('fintech.quick') }}</h2><button class="bt ib" data-close-dialog aria-label="{{ __('v2.close') }}"><x-ui-icon name="close" :size="17"/></button></div>
                <form action="{{ route('search.index') }}" data-quick>
                    <label class="inputIcon"><x-ui-icon name="search"/><input autofocus type="search" name="q" maxlength="120" placeholder="{{ __('fintech.hint') }}" aria-label="{{ __('v2.search_heading') }}"></label>
                </form>
                <div id="hits" data-quick-results aria-live="polite"></div>
            </dialog>
        @endauth
        <div class="stage">
                <header class="topbar">
                    <div class="topinner">
                        <button class="bt ib onlyMobile menu-toggle" type="button" aria-controls="workspace-menu" aria-expanded="false" aria-label="{{ __('ui.menu') }}">
                            <x-ui-icon name="menu" :size="17"/>
                        </button>
                        @auth
                            @if(auth()->user()->status === \App\Enums\AccountStatus::Active && auth()->user()->hasVerifiedEmail())
                                <button type="button" class="finder" data-workspace-search data-dialog="search-dialog">
                                    <x-ui-icon name="search" :size="18" /><span>{{ __('v2.search') }}</span><kbd>Ctrl K</kbd>
                                </button>
                            @endif
                        @endauth
                        <div class="right">
                            @unless($hasInbox && auth()->user()?->hasVerifiedEmail() && auth()->user()->status->value === "active")<x-locale-selector compact />@endunless
                            @if(auth()->user()?->status === \App\Enums\AccountStatus::Active && auth()->user()->hasVerifiedEmail())
                                <a href="{{ route('calendar') }}" class="datelink">
                                    <x-ui-icon name="calendar" :size="17" />
                                    @php($today = now(auth()->user()->timezone)->locale(app()->getLocale()))
                                    <time datetime="{{ $today->toDateString() }}" data-user-zone="{{ auth()->user()->timezone }}">{{ $today->isoFormat('ddd, D MMM YYYY') }}</time>
                                </a>
                                @if($hasInbox)
                                    <x-locale-selector compact />
                                    <x-inbox-menu :unread="$inboxUnread" />
                                @endif
                                <a href="{{ route('profile.edit') }}" class="mobileAva" aria-label="{{ __('ui.profile') }}"><span class="ava">{{ $initials }}</span></a>
                            @endif

                        </div>
                    </div>
                </header>
            <main id="main" tabindex="-1">
                <x-page-feedback />
                @yield('content')
            </main>
            <footer><span>ZanevSpace</span><a class="more" href="{{ route('catalog.credits') }}">{{ __('fintech.credits') }} <x-ui-icon name="arrow" :size="14"/></a></footer>
        </div>
    @endif
    </div>
</body>
</html>
