@extends('layouts.app')

@section('title', __('alerts.preferences'))
@section('section', __('ui.profile'))

@section('content')
    <x-profile-layout area="alerts">
        <section class="card ac-box">
            <div class="ac-header"><h2>{{ __('alerts.preferences') }}</h2></div>
            <p>{{ __('profile_settings.alert_intro') }}</p>
            {{-- Los días múltiples y los resúmenes vigentes se conservan dentro del control de antelación. --}}
            <form class="ac-form-alerts" method="POST" action="{{ route('inbox.settings.save') }}" id="profile-alerts"
                  data-profile-autosave="{{ route('inbox.settings', [], false) }}" data-saved-message="{{ __('alerts.saved') }}"
                  data-failed-message="{{ __('profile_settings.save_failed') }}">
                @csrf @method('PUT')
                @foreach (['web'=>'inbox','email'=>'mail','telegram'=>'send'] as $channel => $icon)
                    <label class="ac-channel"><span class="ac-chip ac-{{ $icon }}"><x-ui-icon :name="$icon" :size="19"/></span>
                        <span class="ac-grow"><b>{{ $channel === 'web' ? __('profile_settings.web_inbox') : __('alerts.channel_'.$channel) }}</b><small>{{ __('profile_settings.channel_'.$channel) }}</small></span>
                        <input class="switch" type="checkbox" role="switch" name="{{ $channel }}" value="1"
                               @checked($preferences[$channel]) @disabled($channel === 'telegram' && !$telegramLinked)>
                    </label>
                @endforeach
                <details class="ac-extra ac-lead">
                    <summary><b>{{ __('profile_settings.lead') }}</b>
                        <span><b data-profile-lead data-count-label="{{ __('profile_settings.lead_count') }}">{{ count($preferences['days']) === 1 ? trans_choice('alerts.lead', $preferences['days'][0]) : __('profile_settings.lead_count', ['count' => count($preferences['days'])]) }}</b> <x-ui-icon name="chevron-down" :size="16"/></span>
                    </summary>
                    <fieldset>
                        <legend class="sr-only">{{ __('alerts.days') }}</legend>
                        @foreach ($days as $day)
                            <label class="bt soft">{{ trans_choice('alerts.lead', $day) }}
                                <input type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day, $preferences['days'], true))>
                            </label>
                        @endforeach
                    </fieldset>
                    @foreach (['weekly','monthly'] as $frequency)
                        <label class="ac-channel"><b class="ac-grow">{{ __('alerts.kind_'.$frequency) }}</b>
                            <input class="switch" type="checkbox" role="switch" name="{{ $frequency }}" value="1" @checked($preferences[$frequency])>
                        </label>
                    @endforeach
                </details>
                <a class="ac-action" href="{{ route('inbox.index') }}">{{ __('profile_settings.open_inbox') }}<x-ui-icon name="arrow-right" :size="16"/></a>
                <span class="sr-only" role="status" data-profile-save-status></span>
                <button class="bt soft" type="button" data-profile-save-retry hidden>{{ __('profile_settings.retry') }}</button>
                <noscript><button class="bt primary" type="submit">{{ __('account.save') }}</button></noscript>
            </form>
            @if ($telegramAvailable || $telegramLinked)
                <details class="ac-extra" @if (session('telegram_start') || $errors->hasAny(['telegram','telegram_code'])) open @endif>
                    <summary>{{ __('alerts.channel_telegram') }}</summary>
                    @include('inbox.telegram')
                </details>
            @endif
        </section>
        <section class="card ac-box" id="subscription-reminders">
            <h2>{{ __('profile_settings.per_subscription') }}</h2>
            <p>{{ __('profile_settings.per_subscription_intro') }}</p>
            <div class="ac-services">
                @forelse ($subscriptions as $item)
                    <form class="ac-channel" method="POST" action="{{ route('inbox.subscription.toggle', $item) }}"
                          data-profile-autosave="{{ route('inbox.settings', [], false) }}" data-saved-message="{{ __('alerts.saved') }}"
                          data-failed-message="{{ __('profile_settings.save_failed') }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="page" value="{{ $subscriptions->currentPage() }}">
                        <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="34"/>
                        <label class="ac-grow" for="alert-subscription-{{ $item->id }}"><b>{{ $item->name }}</b><small>{{ $item->plan }}</small></label>
                        <input type="hidden" name="enabled" value="0">
                        <input class="switch" type="checkbox" role="switch" name="enabled" value="1" id="alert-subscription-{{ $item->id }}"
                            @checked($item->alerts_enabled === null || (bool) $item->alerts_enabled)>
                        <span class="sr-only" role="status" data-profile-save-status></span>
                        <button class="bt soft small" type="button" data-profile-save-retry hidden>{{ __('profile_settings.retry') }}</button>
                        <noscript><button class="bt soft small" type="submit" aria-label="{{ __('profile_settings.save_device_alert', ['name' => $item->name]) }}">{{ __('account.save') }}</button></noscript>
                    </form>
                @empty
                    <a class="ac-action" href="{{ route('subscriptions.create') }}">{{ __('subscriptions.create') }}</a>
                @endforelse
            </div>
            {{ $subscriptions->links() }}
        </section>
    </x-profile-layout>
@endsection
