@extends('layouts.app')
@section('title', __('alerts.preferences'))
@section('content')
    <header class="pagehead"><h1>{{ __('alerts.preferences') }}</h1>
        <a class="bt soft" href="{{ route('inbox.index') }}">{{ __('v2.inbox') }}</a>
    </header>
    <x-panel>
        <form class="field-stack" method="POST" action="{{ route('inbox.settings.save') }}">@csrf @method('PUT')
            <fieldset>
                <legend>{{ __('alerts.channels') }}</legend>
                @foreach (['web','email','telegram'] as $channel)
                    @if($channel !== 'telegram' || $telegramLinked)
                        <label class="switchrow">{{ __('alerts.channel_'.$channel) }} <input class="switch" type="checkbox" name="{{ $channel }}" value="1" @checked($preferences[$channel])></label>
                    @endif
                @endforeach
            </fieldset>
            <fieldset>
                <legend>{{ __('alerts.days') }}</legend>
                @foreach ($days as $day)
                    <label class="bt soft">{{ trans_choice('alerts.lead', $day) }} <input type="checkbox" name="days[]" value="{{ $day }}" @checked(in_array($day, $preferences['days'], true))></label>
                @endforeach
            </fieldset>
            <fieldset>
                <legend>{{ __('alerts.digests') }}</legend>
                @foreach (['weekly','monthly'] as $frequency)
                    <label class="switchrow">{{ __('alerts.kind_'.$frequency) }} <input class="switch" type="checkbox" name="{{ $frequency }}" value="1" @checked($preferences[$frequency])></label>
                @endforeach
            </fieldset>
            <button type="submit" class="bt primary">{{ __('account.save') }}</button>
        </form>
    </x-panel>
    @if ($telegramAvailable || $telegramLinked)
        @include('inbox.telegram')
    @endif
@endsection
