{{-- Nota de aprendizaje. El resumen enlaza operaciones según la capacidad, manteniendo el detalle existente por rango. --}}
@extends('layouts.app')
@section('title', __('admin_nova.title'))
@section('section', __('admin_nova.title'))

@section('content')
@php
    $colors = ['users'=>'#59efc2', 'registrations'=>'#77adff', 'pending'=>'#b19aff', 'incidents'=>'#ffbd75'];
    $icons = ['users'=>'users', 'registrations'=>'user-plus', 'pending'=>'clock-3', 'incidents'=>'triangle-alert'];
    $locale = app()->getLocale();
    $format = fn ($number, $places = 0) => number_format($number, $places, $locale === 'es' ? ',' : '.', $locale === 'es' ? '.' : ',');
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value, 'UTC')->tz(auth()->user()->timezone)->locale($locale);
    $health = [
        'web'=>['globe', __('admin_nova.unmeasured'), false],
        'laravel'=>['layers', __('admin_nova.responding'), true],
        'database'=>['database', $databaseMs > 0 ? $format($databaseMs).' ms' : '<1 ms', true],
        'mail'=>['mail', __('admin_nova.unmeasured'), false],
        'scheduler'=>['clock-3', __('admin_nova.'.($scheduled ? 'enabled' : 'disabled')), false],
    ];
@endphp

{{-- La estructura del original conserva cuatro tarjetas, una gráfica y dos filas de paneles. --}}
<div class="adm-page nova-admin-overview" data-admin-overview>
    <header class="pagehead page-head">
        <div>
            <div class="adm-title"><h1>{{ __('admin_nova.title') }}</h1><span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('admin_nova.platform_data') }}</span></div>
            <p>{{ __('admin_nova.description') }}</p>
        </div>
        <div class="adm-controls">
            <form method="GET" action="{{ route('admin.overview') }}" class="adm-range">
                <x-ui-icon name="calendar-days" :size="17"/>
                <select name="range" aria-label="{{ __('admin_nova.period') }}">
                    @foreach(\App\Services\AdminOverview::WINDOWS as $key => $_)
                        <option value="{{ $key }}" @selected($range === $key)>{{ __('admin_nova.ranges.'.$key) }}</option>
                    @endforeach
                </select>
                <noscript><button class="bt soft" type="submit">{{ __('admin_nova.apply') }}</button></noscript>
            </form>
            @can('view-monitor')
                <a class="bt primary" href="{{ route('admin.monitor.index', ['window'=>$range]) }}"><x-ui-icon name="activity" :size="17"/>{{ __('admin_nova.monitor') }}</a>
            @else
                <button type="button" class="bt soft" data-dialog="adm-monitor"><x-ui-icon name="triangle-alert" :size="17"/>{{ __('monitor.queue_incidents') }}</button>
            @endcan
        </div>
    </header>

    <div class="adm-stack">
        <div class="adm-kpis">
            @foreach($metrics as $key => $metric)
                <button class="card adm-kpi" type="button" data-admin-metric="{{ $key }}" style="--adm-color:{{ $colors[$key] }}"
                    aria-controls="adm-graph-{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                    <span class="adm-kpi-title"><x-ui-icon :name="$icons[$key]" :size="17"/>{{ __('admin_nova.metrics.'.$key) }}</span>
                    <span class="adm-value" data-admin-value="{{ $metric['value'] }}">{{ $format($metric['value']) }}</span>
                    @if($key === 'pending')
                        <span class="adm-delta adm-neutral">{{ __('admin_nova.current_queue') }}</span>
                    @elseif($metric['delta'] === null)
                        <span class="adm-delta adm-neutral">{{ __('admin_nova.no_comparison') }}</span>
                    @else
                        <span @class(['adm-delta', 'adm-negative' => $key === 'incidents' ? $metric['delta'] > 0 : $metric['delta'] < 0])>
                            <span class="sr-only">{{ __('admin_nova.comparison') }}</span>{{ $metric['delta'] > 0 ? '+' : '' }}{{ $format($metric['delta'], 1) }} %
                        </span>
                    @endif
                    <svg class="adm-spark" viewBox="0 0 120 35" aria-hidden="true">
                        <defs><linearGradient id="adm-spark-{{ $key }}" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".2"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></linearGradient></defs>
                        <path d="{{ $metric['spark'] }} V35 H0 Z" fill="url(#adm-spark-{{ $key }})"/>
                        <path d="{{ $metric['spark'] }}" stroke="currentColor" stroke-width="1.7" fill="none" vector-effect="non-scaling-stroke"/>
                    </svg>
                </button>
            @endforeach
        </div>

        <div class="adm-split">
            @foreach($metrics as $key => $metric)
                <article id="adm-graph-{{ $key }}" class="card padded adm-graph" data-admin-graph="{{ $key }}" style="--adm-color:{{ $colors[$key] }}" @if(! $loop->first) hidden @endif>
                    <div class="adm-head"><h2>{{ __('admin_nova.metrics.'.$key) }}</h2>
                        <button class="adm-data-trigger" type="button" data-dialog="adm-table-{{ $key }}"><x-ui-icon name="table-2" :size="15"/>{{ __('admin_nova.view_data') }}</button>
                    </div>
                    <div class="adm-legend"><span><i class="adm-dot"></i>{{ __('admin_nova.current') }}</span><span><i></i>{{ __('admin_nova.previous') }}</span></div>
                    <div class="adm-plot">
                        <div class="adm-plot-area" role="slider" tabindex="0" aria-label="{{ __('admin_nova.metrics.'.$key) }}"
                            aria-valuemin="1" aria-valuemax="{{ count($metric['points']) }}" aria-valuenow="1"
                            aria-valuetext="{{ $metric['points'][0]['label'] }} · {{ $format($metric['points'][0]['current']) }}"
                            data-points="{{ json_encode($metric['points'], JSON_THROW_ON_ERROR) }}"
                            data-previous="{{ __('admin_nova.previous') }}">
                            @foreach($metric['grid'] as $tick)
                                <div class="adm-gridline" style="top:{{ 25 * $loop->index }}%"><span>{{ $format($tick) }}</span></div>
                            @endforeach
                            <svg viewBox="0 0 720 200" preserveAspectRatio="none" aria-hidden="true">
                                <defs><linearGradient id="adm-fill-{{ $key }}" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".32"/><stop offset="1" stop-color="currentColor" stop-opacity=".01"/></linearGradient></defs>
                                <path d="{{ $metric['path'] }} V200 H0 Z" fill="url(#adm-fill-{{ $key }})"/>
                                <path d="{{ $metric['past'] }}" stroke="var(--faint)" stroke-width="1.6" stroke-dasharray="4 5" opacity=".8" fill="none" vector-effect="non-scaling-stroke"/>
                                <path d="{{ $metric['path'] }}" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
                            </svg>
                            <div class="adm-hair" hidden><span></span></div>
                            <div class="adm-tip" aria-hidden="true" hidden><small></small><strong></strong><span></span></div>
                        </div>
                        <div class="adm-ticks" aria-hidden="true">
                            @foreach($metric['points'] as $point)
                                <span style="left:{{ $point['x'] }}%">{{ $point['tick'] }}</span>
                            @endforeach
                        </div>
                    </div>
                </article>
            @endforeach

            <article class="card padded adm-health">
                <div class="adm-head"><h2>{{ __('admin_nova.system') }}</h2><span class="badge adm-health-badge">{{ __('admin_nova.checked') }}</span></div>
                <div class="adm-availability"><strong>—</strong><small>{{ __('admin_nova.uptime') }} · {{ __('admin_nova.unmeasured') }}</small></div>
                <div class="adm-uptime" aria-hidden="true">@for($sample = 0; $sample < 60; $sample++)<i></i>@endfor</div>
                <div class="adm-services">
                    @foreach($health as $key => [$icon, $status, $measured])
                        <button type="button" class="adm-service" data-dialog="adm-service-{{ $key }}">
                            <x-ui-icon :name="$icon" :size="17"/><strong>{{ __('admin_nova.health.'.$key) }}</strong><small>{{ $status }}</small>
                            <span @class(['adm-dot', 'adm-measured' => $measured])></span><x-ui-icon name="chevron-right" :size="14"/>
                        </button>
                    @endforeach
                </div>
            </article>
        </div>

        <div class="adm-lower">
            <article class="card padded adm-activity">
                <div class="adm-head"><h2>{{ __('admin_nova.activity') }}</h2><button class="adm-link" type="button" data-dialog="adm-events">{{ __('admin_nova.view_activity') }}<x-ui-icon name="arrow-up-right" :size="15"/></button></div>
                <div>
                    @forelse($events->take(4) as $record)
                        @php($happened = $date($record->created_at))
                        <button type="button" class="adm-event" data-dialog="adm-event-{{ $loop->index }}">
                            <span class="adm-icon"><x-ui-icon name="activity" :size="16"/></span>
                            <span class="adm-caption"><strong>{{ __('admin_nova.actions.'.str_replace('.', '_', $record->action)) }}</strong><small>{{ __('admin_nova.audit') }}</small></span>
                            <time datetime="{{ $happened->toIso8601String() }}">{{ $happened->isoFormat('LT') }}</time><x-ui-icon name="chevron-right" :size="16"/>
                        </button>
                    @empty
                        <x-empty-state :title="__('admin_nova.no_events')" />
                    @endforelse
                </div>
            </article>

            <article class="card padded adm-modules">
                <div class="adm-head"><h2>{{ __('admin_nova.shortcuts') }}</h2></div>
                <div>
                    <a href="{{ route('admin.users.index', ['status'=>'pending_approval']) }}">
                        <span class="adm-icon" style="--adm-color:#8297fa"><x-ui-icon name="users" :size="18"/></span>
                        <span class="adm-caption"><strong>{{ __('admin_nova.metrics.users') }}</strong><small>{{ trans_choice('admin_nova.pending_short', $metrics['pending']['value'], ['count'=>$format($metrics['pending']['value'])]) }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                    </a>
                    @can('manage-catalog')
                        <a href="{{ route('admin.services.index') }}">
                            <span class="adm-icon" style="--adm-color:#50e7c2"><x-ui-icon name="shapes" :size="18"/></span>
                            <span class="adm-caption"><strong>{{ __('admin_nova.brands') }}</strong><small>{{ $format($services) }} {{ __('admin_nova.services') }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                        </a>
                    @endcan
                    @can('manage-ranks')
                        <a href="{{ route('admin.permissions.index') }}">
                            <span class="adm-icon" style="--adm-color:#b499fc"><x-ui-icon name="shield-check" :size="18"/></span>
                            <span class="adm-caption"><strong>{{ __('admin_nova.permissions') }}</strong><small>{{ $roles }} {{ __('admin_nova.roles') }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                        </a>
                    @endcan
                    @can('operate-jobs')
                        <a href="{{ route('admin.operations.index') }}">
                            <span class="adm-icon" style="--adm-color:#f2c56f"><x-ui-icon name="workflow" :size="18"/></span>
                            <span class="adm-caption"><strong>{{ __('admin_nova.operations') }}</strong><small>{{ __('admin_nova.operations_hint') }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                        </a>
                    @else
                        <button type="button" data-dialog="adm-operations">
                            <span class="adm-icon" style="--adm-color:#f2c56f"><x-ui-icon name="workflow" :size="18"/></span>
                            <span class="adm-caption"><strong>{{ __('operations.queue_summary') }}</strong><small>{{ __('admin_nova.operations_hint') }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                        </button>
                    @endcan
                    @can('view-monitor')
                        <a href="{{ route('admin.monitor.index', ['window'=>$range]) }}">
                            <span class="adm-icon" style="--adm-color:#f2c56f"><x-ui-icon name="activity" :size="18"/></span>
                            <span class="adm-caption"><strong>{{ __('admin_nova.monitor') }}</strong><small>{{ __('admin_nova.monitor_hint') }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                        </a>
                    @endcan
                    @can('approval-policy')
                        <button type="button" data-dialog="adm-settings">
                            <span class="adm-icon" style="--adm-color:#8297fa"><x-ui-icon name="settings-2" :size="18"/></span>
                            <span class="adm-caption"><strong>{{ __('admin_nova.settings') }}</strong><small>{{ __('admin_nova.settings_hint') }}</small></span><x-ui-icon name="arrow-up-right" :size="16"/>
                        </button>
                    @endcan
                </div>
            </article>
        </div>
    </div>

    @include('admin.overview-details')
    <p class="sr-only" role="status" data-admin-status></p>
</div>
@endsection
