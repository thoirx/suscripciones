{{-- El estado viene de la cuenta autenticada. El formulario solo se muestra mientras falta verificarla. --}}
@extends('layouts.identity')

@section('title', __('account.status'))

@section('identity-content')
    @php
        $verify = $account->status === \App\Enums\AccountStatus::Verification;
        $waiting = $account->status === \App\Enums\AccountStatus::Approval;
        $active = $account->status === \App\Enums\AccountStatus::Active;
    @endphp
    <span class="pub-cue"><x-ui-icon :name="$verify ? 'mail-check' : 'circle-check'" :size="22" /></span>
    <h1 id="identity-title">{{ $waiting ? __('nova-public.identity.verified') : __('account.'.$account->status->value) }}</h1>
    <p>@if ($waiting){{ __('account.pending_approval') }}. @endif{{ __('account.'.$account->status->value.'_detail') }}</p>
    <x-page-feedback />
    @if ($verify)
        <form id="verify" class="pub-authform" method="POST" action="{{ route('verification.verify') }}" data-processing="{{ __('feedback.processing') }}">
            @csrf
            <x-form-feedback form="verification.verify" :fields="['account_code' => ['account-code', __('account.code')]]" />
            <x-account-code-field form="verification.verify" />
            <button type="submit" class="btn primary"><span data-submit-label>{{ __('account.verify_button') }}</span><x-ui-icon name="arrow-right" :size="18" /></button>
        </form>
        <form class="pub-remind" method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit">{{ __('account.resend') }}</button>
        </form>
    @else
        <div class="pub-buttons">
            <a class="btn primary" href="{{ route($active ? 'dashboard' : 'home') }}">{{ $active ? __('fintech.dashboard') : __('nova-public.identity.home') }}<x-ui-icon name="arrow-right" :size="17" /></a>
            <a class="btn ghost" href="{{ route('demo.show', ['language'=>app()->getLocale()]) }}">{{ __('nova-public.demo') }}</a>
        </div>
    @endif
    <form class="pub-cross" action="{{ route('logout') }}" method="POST">
        @csrf
        <button type="submit">{{ __('ui.logout') }}</button>
    </form>
@endsection
