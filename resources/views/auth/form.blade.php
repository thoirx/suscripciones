@extends('layouts.identity')

@php
    $challenge = $mode === 'reset-challenge';
    $label = $challenge ? 'reset' : $mode;
@endphp
@section('title', __('account.'.$label))
@section('section', __('account.'.$label))

@section('meta')
    @if($mode !== 'reset' && \App\Http\Middleware\VerifyTurnstile::siteKey())
        <meta http-equiv="Content-Security-Policy" content="script-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com">
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
@endsection

@section('identity-content')
        <h1>{{ __('account.'.match ($mode) { 'login' => 'login_heading', 'register' => 'register_heading', default => $label }) }}</h1>
        <p>{{ __(match ($mode) { 'register' => 'account.register_intro', 'login' => 'fintech.access', 'reset-challenge' => 'account.reset_challenge', 'reset' => 'account.reset_intro', default => 'fintech.'.$mode }) }}</p>
        @php
            $action = match ($mode) {
                'forgot' => route('password.email'),
                'reset' => route('password.update'),
                'reset-challenge' => route('password.challenge'),
                default => route($mode),
            };
        @endphp
        <form id="auth" class="identity-form" method="POST" action="{{ $action }}">
            @csrf
            @if ($mode === 'register')
                <div class="field">
                    <span><label for="name">{{ __('account.name') }}</label></span>
                    <input id="name" name="name" value="{{ old('name') }}" placeholder="Alex" autocomplete="name" maxlength="120" required>
                </div>
            @endif
            @unless ($challenge)
            <div class="field">
                <span><label for="email">{{ __('account.email') }}</label></span>
                <input id="email" name="email" placeholder="alex@example.test" type="email" @if(in_array($mode, ['login', 'register'], true)) value="{{ old('email') }}" @endif maxlength="254" autocomplete="email" required>
            </div>
            @endunless
            @if ($mode === 'reset')
                <x-account-code-field />
            @endif
            @if (in_array($mode, ['login', 'register', 'reset'], true))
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
            @if ($mode !== 'reset')
                <x-turnstile :mode="$label" />
            @endif
            <p class="demoNote"><x-ui-icon name="shield-check" :size="17"/>{{ __('fintech.privacy') }}</p>
            <button type="submit" class="bt primary"><x-ui-icon name="arrow-right" :size="17"/>{{ $challenge ? __('account.continue_to_code') : __('account.'.$mode) }}</button>
        </form>
        <div class="authlinks">
            @if ($mode === 'login')
                {{ __('fintech.not_yet') }} <a class="more" href="{{ route('register') }}">{{ __('fintech.sign_up') }}</a>
            @else
                @if ($mode === 'forgot')
                    <a class="more" href="{{ route('password.reset') }}">{{ __('account.have_code') }}</a>
                @elseif ($label === 'reset')
                    <a class="more" href="{{ route('password.request') }}">{{ __('account.request_code') }}</a>
                @endif
                <a class="more" href="{{ route('login') }}">{{ __('fintech.back_login') }}</a>
            @endif
        </div>
        <a class="bt soft" href="{{ route('home') }}"><x-ui-icon name="play" :size="17"/>{{ __('fintech.to_home') }}</a>
@endsection
