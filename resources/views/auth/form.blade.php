{{-- Nota de aprendizaje. Cada modo tiene su propio POST. Laravel conserva la validación y las cuotas. --}}
@extends('layouts.identity')

@section('title', __('account.'.$mode))

@section('identity-content')
    @php
        $formId = match ($mode) {
            'forgot' => 'password.email', 'reset' => 'password.update',
            'register' => 'register.store', 'login' => 'login.store',
        };
        $icon = match ($mode) {
            'forgot' => 'key-round', 'reset' => 'lock-keyhole', 'register' => 'user-plus', 'login' => 'log-in',
        };
        $newPassword = in_array($mode, ['register', 'reset'], true);
        $passwordLabel = $mode === 'reset' ? __('nova-public.identity.reset.title') : __('account.password');
    @endphp
    <span class="pub-cue"><x-ui-icon :name="$icon" :size="22" /></span>
    <h1 id="identity-title">{{ __('nova-public.identity.'.$mode.'.title') }}</h1>
    <p>{{ __('nova-public.identity.'.$mode.'.intro') }}</p>
    <x-page-feedback />
    <form id="auth" class="pub-authform" method="POST" action="{{ route($formId) }}" data-processing="{{ __('feedback.processing') }}">
        @csrf
        <x-form-feedback :form="$formId" :fields="[
            'name' => ['name', __('nova-public.identity.name')], 'email' => ['email', __('account.email')],
            'password' => ['password', $passwordLabel], 'password_confirmation' => ['password-confirmation', __('account.confirm_password')],
            'account_code' => ['account-code', __('account.code')],
        ]" />
        @if ($mode === 'register')
            <x-identity-field name="name" :label="__('nova-public.identity.name')" icon="user" autocomplete="name"
                :placeholder="__('nova-public.identity.name_hint')" :value="old('name')" :max="120" :form="$formId" />
        @endif
        <x-identity-field name="email" :label="__('account.email')" type="email" icon="mail" autocomplete="email"
            :value="in_array($mode, ['login','register'], true) ? old('email') : null" :max="254" :form="$formId" />
        @if ($mode === 'reset')
            <x-account-code-field :form="$formId" />
        @endif
        @if ($mode !== 'forgot')
            <x-identity-field name="password" :label="$passwordLabel" type="password" icon="lock-keyhole"
                :autocomplete="$newPassword ? 'new-password' : 'current-password'" placeholder="••••••••••••"
                :min="$newPassword ? 12 : null" :max="72" :help="$newPassword ? __('feedback.password_length') : null" :form="$formId">
                @if ($mode === 'login')
                    <a href="{{ route('password.request') }}">{{ __('nova-public.identity.forgot_link') }}</a>
                @endif
            </x-identity-field>
        @endif
        @if ($newPassword)
            <x-identity-field name="password_confirmation" id="password-confirmation" :label="__('account.confirm_password')"
                type="password" icon="lock-keyhole" autocomplete="new-password" placeholder="••••••••••••" :max="72" :form="$formId"
                :confirmation="__('feedback.confirmation')" />
        @endif
        <button type="submit" class="btn primary">
            <span data-submit-label>{{ __('nova-public.identity.'.$mode.'.submit') }}</span><x-ui-icon name="arrow-right" :size="18" />
        </button>
    </form>
    @if ($mode === 'reset')
        <div class="pub-remind"><a href="{{ route('password.request') }}">{{ __('account.request_code') }}</a></div>
    @endif
    <div class="pub-cross">
        @if ($mode === 'login')
            {{ __('fintech.not_yet') }} <a href="{{ route('register') }}">{{ __('account.register') }}</a>
        @else
            @if ($mode === 'forgot')
                <a href="{{ route('password.reset') }}">{{ __('account.have_code') }}</a>
            @endif
            <a href="{{ route('login') }}">{{ __('nova-public.identity.back_login') }}</a>
        @endif
    </div>
@endsection
