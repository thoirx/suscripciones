@extends('layouts.identity')

@section('title', __('account.status'))
@section('section', __('account.status'))

@section('identity-content')
    @php($verify = $account->status === \App\Enums\AccountStatus::Verification)
    <h1>{{ $verify ? __('fintech.check_mail') : __('account.'.$account->status->value) }}</h1>
    <p>{{ __('account.'.$account->status->value.'_detail') }}</p>
    <p class="demoNote"><x-ui-icon name="shield-check" :size="16"/>{{ __('fintech.privacy') }}</p>
    @if($verify)
        <form class="identity-form" method="POST" action="{{ route('verification.verify') }}" data-processing="{{ __('feedback.processing') }}">
            @csrf
            <x-form-feedback form="verification.verify" :fields="['account_code' => ['account-code', __('account.code')]]" />
            <x-account-code-field form="verification.verify" />
            <button class="bt primary"><x-ui-icon name="arrow-right" :size="17"/><span data-submit-label>{{ __('account.verify_button') }}</span></button>
        </form>
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button class="bt soft">{{ __('account.resend') }}</button>
        </form>
    @elseif ($account->status === \App\Enums\AccountStatus::Active)
        <a class="bt primary" href="{{ route('profile.edit') }}">{{ __('ui.profile') }}</a>
    @endif
    <div class="authlinks">
        <form action="{{ route('logout') }}" method="POST">@csrf
            <button class="more" type="submit">{{ __('ui.logout') }}</button>
        </form>
    </div>
    <a class="bt soft" href="{{ route('home') }}"><x-ui-icon name="play" :size="17"/>{{ __('fintech.to_home') }}</a>
@endsection
