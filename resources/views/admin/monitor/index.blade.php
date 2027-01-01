@extends('layouts.app')
@section('title', __('monitor.title'))
@section('section', __('monitor.title'))

@section('content')
{{-- La navegación normal funciona sin JavaScript. El refresco reutiliza la misma lectura protegida. --}}
<div class="adm-page nova-admin-overview nova-monitor" data-monitor
    data-updated="{{ __('monitor.updated') }}" data-error="{{ __('monitor.retry') }}"
    data-forbidden="{{ __('monitor.permission_changed') }}" data-paused="{{ __('monitor.paused') }}"
    data-polling="{{ __('monitor.polling') }}">
    <header class="pagehead page-head">
        <div>
            <div class="adm-title"><h1>{{ __('monitor.title') }}</h1><span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('monitor.platform') }}</span></div>
            <p>{{ __('monitor.description') }}</p>
        </div>
        <form method="GET" action="{{ route('admin.monitor.index') }}" class="adm-controls" data-monitor-form>
            <label class="adm-range">
                <x-ui-icon name="calendar-days" :size="17"/>
                <select name="window" aria-label="{{ __('monitor.period') }}">
                    @foreach($windows as $key)
                        <option value="{{ $key }}" @selected($window === $key)>{{ __('admin_nova.ranges.'.$key) }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="bt soft"><x-ui-icon name="refresh-cw" :size="17"/>{{ __('monitor.refresh') }}</button>
            <button type="button" class="bt primary" data-monitor-auto aria-pressed="false" hidden>
                <x-ui-icon name="play" :size="17" data-monitor-play/><x-ui-icon name="pause" :size="17" data-monitor-pause/>
                {{ __('monitor.automatic') }}
            </button>
        </form>
    </header>
    <div class="adm-time">
        <i class="adm-dot" aria-hidden="true"></i><span data-monitor-mode>{{ __('monitor.paused') }}</span>
        <time data-monitor-time datetime="{{ $refreshed->toIso8601String() }}" aria-label="{{ __('monitor.checked') }} · {{ $refreshed->isoFormat('L LTS') }}">{{ $refreshed->isoFormat('D MMM YYYY · LTS') }}</time>
    </div>
    <p class="monitor-feedback" role="status" data-monitor-feedback></p>
    @include('admin.monitor.snapshot')
</div>
@endsection
