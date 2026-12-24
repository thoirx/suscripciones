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
    @endif
@endsection

@section('identity-content')
        <h1>{{ __('account.'.match ($mode) { 'login' => 'login_heading', 'register' => 'register_heading', default => $label }) }}</h1>
        <p>{{ __(match ($mode) { 'register' => 'account.register_intro', 'login' => 'fintech.access', 'reset-challenge' => 'account.reset_challenge', 'reset' => 'account.reset_intro', default => 'fintech.'.$mode }) }}</p>
        @php
            $formId = match ($mode) {
                'forgot' => 'password.email', 'reset' => 'password.update',
                'reset-challenge' => 'password.challenge',
                'register' => 'register.store', 'login' => 'login.store',
            };
            $hasError = fn ($name) => session('feedback_form') === $formId && $errors->has($name);
            $newPassword = in_array($mode, ['register', 'reset'], true);
        @endphp
        <form id="auth" class="identity-form" method="POST" action="{{ route($formId) }}" data-processing="{{ __('feedback.processing') }}">
            @csrf
            <x-form-feedback :form="$formId" :fields="[
                'name' => ['name', __('account.name')], 'email' => ['email', __('account.email')],
                'password' => ['password', __('account.password')],
                'password_confirmation' => ['password-confirmation', __('account.confirm_password')], 'account_code' => ['account-code', __('account.code')],
                'cf-turnstile-response' => ['turnstile-check', __('feedback.security_check')],
            ]" />
            @if ($mode === 'register')
                <div class="field zs-field">
                    <span><label for="name">{{ __('account.name') }}</label></span>
                    <input id="name" name="name" value="{{ old('name') }}" placeholder="Alex" autocomplete="name" maxlength="120" required
                        @if ($hasError('name')) aria-invalid="true" aria-describedby="name-error" @endif>
                    <x-field-feedback name="name" id="name" :form="$formId" />
                </div>
            @endif
            @unless ($challenge)
            <div class="field zs-field">
                <span><label for="email">{{ __('account.email') }}</label></span>
                <input id="email" name="email" placeholder="alex@example.test" type="email" @if(in_array($mode, ['login', 'register'], true)) value="{{ old('email') }}" @endif maxlength="254" autocomplete="email" required
                    @if ($hasError('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                <x-field-feedback name="email" id="email" :form="$formId" />
            </div>
            @endunless
            @if ($mode === 'reset')
                <x-account-code-field :form="$formId" />
            @endif
            @if (in_array($mode, ['login', 'register', 'reset'], true))
                <div class="field zs-field">
                    <span><label for="password">{{ __('account.password') }}</label></span>
                    <span class="password">
                        <input id="password" name="password" type="password" placeholder="••••••••" autocomplete="{{ $mode === 'login' ? 'current-password' : 'new-password' }}" required maxlength="72"
                            @if ($newPassword) minlength="12" @endif
                            @if ($hasError('password')) aria-invalid="true" @endif
                            @if ($newPassword || $hasError('password')) aria-describedby="{{ implode(' ', array_filter([$newPassword ? 'password-help' : null, $hasError('password') ? 'password-error' : null])) }}" @endif>
                        <button class="bt ib" type="button" data-password-toggle="password" data-show="{{ __('v2.show_password') }}" data-hide="{{ __('v2.hide_password') }}" aria-label="{{ __('v2.show_password') }}"><x-ui-icon name="eye" /></button>
                    </span>
                    @if ($newPassword)<small id="password-help">{{ __('feedback.password_length') }}</small>@endif
                    <x-field-feedback name="password" id="password" :form="$formId" />
                </div>
            @endif
            @if (in_array($mode, ['register', 'reset'], true))
                <div class="field zs-field">
                    <span><label for="password-confirmation">{{ __('account.confirm_password') }}</label></span>
                    <span class="password">
                        <input id="password-confirmation" name="password_confirmation" type="password" placeholder="••••••••" autocomplete="new-password" maxlength="72" required
                            data-confirm-password="{{ __('feedback.confirmation') }}" aria-describedby="confirm-password-help{{ $hasError('password_confirmation') ? ' password-confirmation-error' : '' }}"
                            @if ($hasError('password_confirmation')) aria-invalid="true" @endif>
                        <button class="bt ib" type="button" data-password-toggle="password-confirmation" data-show="{{ __('v2.show_password') }}" data-hide="{{ __('v2.hide_password') }}" aria-label="{{ __('v2.show_password') }}"><x-ui-icon name="eye" /></button>
                    </span>
                    <small id="confirm-password-help">{{ __('feedback.confirmation') }}</small>
                    <x-field-feedback name="password_confirmation" id="password-confirmation" :form="$formId" />
                </div>
            @endif
            @if($mode==='login')
                <a class="more" href="{{ route('password.request') }}">{{ __('fintech.faq_pass') }}</a>
            @endif
            @if ($mode !== 'reset')
                <x-turnstile :mode="$label" :form="$formId" />
            @endif
            <p class="demoNote"><x-ui-icon name="shield-check" :size="17"/>{{ __('fintech.privacy') }}</p>
            <button type="submit" class="bt primary"><x-ui-icon name="arrow-right" :size="17"/><span data-submit-label>{{ $challenge ? __('account.continue_to_code') : __('account.'.$mode) }}</span></button>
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
