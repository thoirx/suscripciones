@extends('layouts.app')
@section('layout', 'landing')

@section('content')
    {{-- La cabecera pública ofrece accesos reales y deja la galería al permiso de servidor. --}}
    @php
        $isHome = request()->routeIs('home');
        $identity = trim($__env->yieldContent('public-identity'));
        $account = auth()->user();
        $entry = $account === null ? ($isHome || $identity === 'login' ? 'register' : 'login')
            : ($account->status === \App\Enums\AccountStatus::Active && $account->hasVerifiedEmail() ? 'dashboard' : 'account.status');
        $entryLabel = match ($entry) {
            'register' => 'fintech.signup', 'account.status' => $identity ? 'account.status' : 'fintech.dashboard',
            'dashboard' => 'fintech.dashboard', default => 'fintech.login',
        };
        $links = ['funciones'=>'nova-public.features', 'como'=>'nova-public.how', 'preguntas'=>'nova-public.faq'];
    @endphp
    <div @class(['pub-shell', 'pub-landing' => $isHome, 'pub-legal-page' => ! $isHome && ! $identity, 'pub-login' => $identity === 'login', 'pub-auth' => $identity === 'auth'])>
        <header class="pub-nav pub-limit">
            <div class="pub-brand"><x-brand-logo /></div>
            <nav class="pub-mainnav" id="site-nav" aria-label="{{ __('ui.navigation') }}">
                @foreach ($links as $anchor => $label)
                    <a href="{{ $isHome ? '' : route('home') }}#{{ $anchor }}">{{ __($label) }}</a>
                @endforeach
            </nav>
            <div class="pub-actions">
                <x-locale-selector class="pub-lang" />
                @if ($isHome && ! $account)
                    <a class="pub-signin" href="{{ route('login') }}">{{ __('fintech.login') }}</a>
                @endif
                <div class="pub-entry">
                    <a class="btn primary" href="{{ route($entry) }}">{{ __($entryLabel) }}</a>
                </div>
                <details class="pub-menu">
                    <summary aria-label="{{ __('nova-public.open_menu') }}" aria-controls="site-nav"><x-ui-icon name="menu" :size="22" /></summary>
                    <nav aria-label="{{ __('nova-public.mobile_menu') }}">
                        @foreach ($links as $anchor => $label)
                            <a href="{{ $isHome ? '' : route('home') }}#{{ $anchor }}">{{ __($label) }}</a>
                        @endforeach
                        @guest
                            <a href="{{ route('login') }}">{{ __('fintech.login') }}</a>
                            <a href="{{ route('register') }}">{{ __('fintech.signup') }}</a>
                        @else
                            <a href="{{ route($entry) }}">{{ __($entryLabel) }}</a>
                        @endguest
                        <a href="{{ route('demo.show', ['language'=>app()->getLocale()]) }}">{{ __('nova-public.open_demo') }}</a>
                    </nav>
                </details>
            </div>
        </header>
        <main id="main" tabindex="-1">
            @unless ($identity)<x-page-feedback />@endunless
            @yield('public.content')
        </main>
        <footer class="pub-footer pub-limit">
            <span>ZanevSpace {{ now()->year }}</span>
            <nav aria-label="{{ __('nova-public.footer') }}">
                <a href="{{ route('catalog.trademarks') }}">{{ __('nova-public.trademarks') }}</a>
                <a href="{{ route('catalog.credits') }}">{{ __('fintech.credits') }}</a>
                @can ('manage-ranks')
                    <a href="{{ route('reference.index') }}">{{ __('nova-public.gallery_title') }}<x-ui-icon name="arrow-up-right" :size="14" /></a>
                @endcan
            </nav>
        </footer>
    </div>
@endsection
