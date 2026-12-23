@extends('layouts.identity')

@section('title', __('account.'.$mode))
@section('section', __('account.'.$mode))

@section('meta')
    @if(\App\Http\Middleware\VerifyTurnstile::siteKey())
        <meta http-equiv="Content-Security-Policy" content="script-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com">
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
@endsection

@section('identity-content')
        <h1>{{ __('account.'.match ($mode) { 'login' => 'login_heading', 'register' => 'register_heading', default => $mode }) }}</h1>
        <p>{{ __($mode === 'register' ? 'account.register_intro' : 'fintech.'.($mode === 'login' ? 'access' : $mode)) }}</p>
        @php
            $action = match ($mode) {
                'forgot' => route('password.email'),
                'reset' => route('password.update'),
                default => route($mode),
            };
        @endphp
        <form id="auth" class="identity-form" method="POST" action="{{ $action }}">
            @csrf
            @if ($mode === 'reset')
                <input type="hidden" name="token" value="{{ $token }}">
            @endif
            @if ($mode === 'register')
                <div class="field">
                    <span><label for="name">{{ __('account.name') }}</label></span>
                    <input id="name" name="name" value="{{ old('name') }}" placeholder="Alex" autocomplete="name" maxlength="120" required>
                </div>
            @endif
            @if($mode === 'reset' && !empty($email))
                <input type="hidden" name="email" value="{{ $email }}">
            @else
            <div class="field">
                <span><label for="email">{{ __('account.email') }}</label></span>
                <input id="email" name="email" placeholder="alex@example.test" type="email" value="{{ old('email', $email ?? null) }}" maxlength="254" autocomplete="email" required>
            </div>
            @endif
            @if ($mode !== 'forgot')
                <div class="field">
                    <span><label for="password">{{ __('account.password') }}</label></span>
                    <span class="password">
                        <input id="password" name="password" type="password" placeholder="••••••••" autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}" required>
                        <button class="bt ib" type="button" data-password-toggle="password" data-show="{{ __('v2.show_password') }}" data-hide="{{ __('v2.hide_password') }}" aria-label="{{ __('v2.show_password') }}"><x-ui-icon name="eye" /></button>
                    </span>
                </div>
            @endif
            @if (in_array($mode, ['register', 'reset'], true))
                <div class="field">
                    <span><label for="password-confirmation">{{ __('account.confirm_password') }}</label></span>
                    <span class="password">
                        <input id="password-confirmation" name="password_confirmation" type="password" placeholder="••••••••" autocomplete="new-password" required>
                        <button class="bt ib" type="button" data-password-toggle="password-confirmation" data-show="{{ __('v2.show_password') }}" data-hide="{{ __('v2.hide_password') }}" aria-label="{{ __('v2.show_password') }}"><x-ui-icon name="eye" /></button>
                    </span>
                </div>
            @endif
            @if($mode==='login')
                <a class="more" href="{{ route('password.request') }}">{{ __('fintech.faq_pass') }}</a>
            @endif
            <x-turnstile :mode="$mode" />
            <p class="demoNote"><x-ui-icon name="shield-check" :size="17"/>{{ __('fintech.privacy') }}</p>
            <button type="submit" class="bt primary"><x-ui-icon name="arrow-right" :size="17"/>{{ __('account.'.$mode) }}</button>
        </form>
        <div class="authlinks">
            @if ($mode === 'login')
                {{ __('fintech.not_yet') }} <a class="more" href="{{ route('register') }}">{{ __('fintech.sign_up') }}</a>
            @else
                <a class="more" href="{{ route('login') }}">{{ __('fintech.back_login') }}</a>
            @endif
        </div>
        <a class="bt soft" href="{{ route('home') }}"><x-ui-icon name="play" :size="17"/>{{ __('fintech.to_home') }}</a>
@endsection
