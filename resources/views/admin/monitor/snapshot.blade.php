{{-- Formatea exclusivamente valores agregados. Las rutas y los textos pasan por el escape de Blade. --}}
@php
    $locale = app()->getLocale();
    $format = fn ($n, $places = 0) => number_format($n, $places, $locale === 'es' ? ',' : '.', $locale === 'es' ? '.' : ',');
    $percentile = fn (?array $p, $scale = 1, $unit = ' ms', $places = 0) => $p === null ? __('monitor.no_data')
        : ($p['overflow'] ? '> ' : '≤ ').$format($p['upper_bound'] / $scale, $places).$unit;
    // El histograma conserva milisegundos y milésimas. La presentación de LCP usa segundos.
    $vitalValue = fn (string $name, ?array $p75) => match ($name) {
        'LCP' => $percentile($p75, 1000, ' s', 2),
        'CLS' => $percentile($p75, 1000, '', 3),
        default => $percentile($p75),
    };
    $metricValue = fn (array $reading, bool $isP95) => $reading['value'] === null ? __('monitor.no_data')
        : ($isP95 ? ($reading['overflow'] ? '> ' : '≤ ').$format($reading['value']).' ms' : $format($reading['value']));
    $readingLabel = fn (array $reading, string $key) => $metricValue($reading, $key === 'p95')
        .($key === 'visits' ? '' : ' · '.__('monitor.state.'.$reading['state']));
    $statusColors = [1=>'#b19aff', 2=>'#59efc2', 3=>'#77adff', 4=>'#ffbd75', 5=>'#ff8394'];
    $serviceIcons = ['web'=>'globe', 'laravel'=>'layers', 'database'=>'database', 'smtp'=>'mail', 'scheduler'=>'clock-3'];
    $vitalIcons = ['LCP'=>'panels-top-left', 'INP'=>'mouse-pointer-click', 'CLS'=>'scan'];
    $hasTraffic = $totals['requests'] > 0;
    $stops = [];
    $start = 0;
    if ($hasTraffic) {
        foreach ($statusColors as $class => $color) {
            $count = $totals['status'][$class] ?? 0;
            if ($count === 0) continue;
            $end = $start + 100 * $count / $totals['requests'];
            $stops[] = $color.' '.$start.'% '.$end.'%';
            $start = $end;
        }
    }
@endphp
<div class="adm-stack" data-monitor-snapshot data-window="{{ $window }}" data-checked="{{ $refreshed->toIso8601String() }}"
    data-checked-text="{{ $refreshed->isoFormat('D MMM YYYY · LTS') }}"
    data-checked-label="{{ __('monitor.checked') }} · {{ $refreshed->isoFormat('L LTS') }}">
    <div class="adm-kpis">
        @foreach($cards as $key => $card)
            <button type="button" class="card adm-kpi" data-monitor-metric="{{ $key }}" style="--adm-color:{{ $card['color'] }}"
                aria-controls="monitor-graph-{{ $key }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                <span class="adm-kpi-title"><x-ui-icon :name="$card['icon']" :size="17"/>{{ __('monitor.metrics.'.$key) }}</span>
                <span class="adm-value" data-monitor-value @if($card['total']['value'] !== null) data-value="{{ $card['total']['value'] }}" @endif>{{ $metricValue($card['total'], $key === 'p95') }}</span>
                <span class="adm-delta adm-neutral" data-monitor-coverage="{{ $card['total']['state'] }}">
                    @if($card['delta'] !== null)
                        {{ $card['delta'] > 0 ? '+' : '' }}{{ $format($card['delta'], 1) }} % <span class="sr-only">{{ __('monitor.previous') }}</span>
                    @elseif($key === 'visits')
                        {{ __('monitor.no_counter') }}
                    @else
                        {{ __('monitor.state.'.$card['total']['state']) }}
                    @endif
                </span>
                <svg class="adm-spark" viewBox="0 0 720 200" preserveAspectRatio="none" aria-hidden="true">
                    @foreach($card['paths']['current'] as $segment)
                        <path d="{{ $segment['fill'] }}" fill="currentColor" opacity=".14"/>
                        <path d="{{ $segment['line'] }}" stroke="currentColor" stroke-width="1.7" fill="none" vector-effect="non-scaling-stroke"/>
                    @endforeach
                </svg>
            </button>
        @endforeach
    </div>

    <div class="adm-split">
        @foreach($cards as $key => $card)
            @include('admin.monitor.graph')
        @endforeach
        <article class="card padded adm-health">
            <div class="adm-head"><h2>{{ __('monitor.system') }}</h2><span class="badge adm-health-badge">{{ __('monitor.internal') }}</span></div>
            <div class="adm-availability"><strong>{{ __('monitor.no_data') }}</strong><small>{{ __('monitor.external') }}</small></div>
            <div class="adm-uptime" aria-hidden="true">@for($i = 0; $i < 60; $i++)<i></i>@endfor</div>
            <div class="adm-services">
                @foreach($serviceIcons as $service => $icon)
                    @php
                        $heartbeat = $current['heartbeats'][$service] ?? null;
                        $signal = $heartbeat === null ? 'absent' : ($heartbeat['ok'] ? 'ok' : 'failed');
                    @endphp
                    <button type="button" class="adm-service" data-dialog="monitor-service-{{ $service }}" aria-haspopup="dialog">
                        <x-ui-icon :name="$icon" :size="17"/><strong>{{ __('monitor.services.'.$service) }}</strong>
                        <small>{{ __('monitor.signal.'.$signal) }}</small><i class="adm-dot" data-signal="{{ $signal }}" aria-hidden="true"></i><x-ui-icon name="chevron-right" :size="14"/>
                    </button>
                    <x-nova-dialog id="monitor-service-{{ $service }}" :title="__('monitor.services.'.$service)">
                        <p>{{ __('monitor.signal.'.$signal) }}</p>
                        @if($heartbeat)
                            <p><time datetime="{{ $date($heartbeat['bucket'])->toIso8601String() }}">{{ $date($heartbeat['bucket'])->isoFormat('L LT') }}</time></p>
                        @endif
                        <p>{{ __($service === 'web' ? 'monitor.external_note' : 'monitor.service_note.'.$service) }}</p>
                    </x-nova-dialog>
                @endforeach
            </div>
        </article>
    </div>

    <div class="adm-lower">
        <article class="card padded">
            <div class="adm-head"><h2>{{ __('monitor.routes') }}</h2><small>{{ __('admin_nova.ranges.'.$window) }}</small></div>
            <div class="adm-routes">
                @forelse($routes as $name => $route)
                    <div style="--monitor-route:{{ array_values($statusColors)[$loop->index % count($statusColors)] }}"><span>{{ $name }}</span>
                        <div aria-hidden="true"><i style="width:{{ round(100 * $route['requests'] / $totals['requests'], 2) }}%"></i></div>
                        <b>{{ $format($route['requests']) }}</b><small>{{ $percentile($route['p95']) }}</small>
                    </div>
                @empty
                    <p>{{ $totals['requests'] === 0 ? '0 · '.__('monitor.state.complete') : __('monitor.no_data') }}</p>
                @endforelse
            </div>
            <small>{{ __('monitor.routes_note') }} · {{ __('monitor.state.'.$totals['http_coverage']) }}</small>
        </article>

        <article class="card padded">
            <div class="adm-head"><h2>{{ __('monitor.incidents') }}</h2><small>{{ __('admin_nova.ranges.'.$window) }}</small></div>
            @forelse($incidents as $period)
                @php($incidentTitle = __('monitor.'.(($period['status'][5] ?? 0) > 0 ? 'incident_errors' : 'incident_loss')))
                <button type="button" class="adm-event" data-dialog="monitor-incident-{{ $loop->index }}" aria-haspopup="dialog">
                    <span class="adm-icon monitor-warning"><x-ui-icon name="triangle-alert" :size="16"/></span>
                    <span class="adm-caption"><strong>{{ $incidentTitle }}</strong><small>{{ $date($period['to'])->isoFormat('L LT') }}</small></span><x-ui-icon name="chevron-right" :size="16"/>
                </button>
                <x-nova-dialog id="monitor-incident-{{ $loop->index }}" :title="$incidentTitle">
                    <p>{{ $date($period['from'])->isoFormat('L LT') }} – {{ $date($period['to'])->isoFormat('L LT') }}</p>
                    <div class="stat"><span>{{ __('monitor.incident_errors') }}</span><strong>{{ $period['requests'] === null ? __('monitor.no_data') : $format($period['status'][5] ?? 0) }}</strong></div>
                    <div class="stat"><span>{{ __('monitor.incident_loss') }}</span><strong>{{ $format($period['http_loss_slots']) }}</strong></div>
                    <p>{{ __('monitor.state.'.$period['http_coverage']) }}</p><p>{{ __('monitor.incidents_note') }}</p>
                </x-nova-dialog>
            @empty
                <p>{{ __($totals['requests'] === null ? 'monitor.incidents_unavailable' : 'monitor.incidents_empty') }}</p>
            @endforelse
        </article>
    </div>

    <div class="adm-lower">
        <article class="card padded">
            <div class="adm-head"><h2>{{ __('monitor.responses') }}</h2><small>{{ __('monitor.state.'.$totals['http_coverage']) }}</small></div>
            <div class="adm-http">
                <div class="adm-http-ring" @if($hasTraffic) style="background:conic-gradient({{ implode(',', $stops) }})" @endif>
                    <span><strong>{{ $hasTraffic ? $format(100 * ($totals['status'][2] ?? 0) / $totals['requests'], 1).' %' : ($totals['requests'] === 0 ? '0' : __('monitor.no_data')) }}</strong>
                        <small @if($hasTraffic) title="{{ __('monitor.percent_share') }}" @endif>{{ __($hasTraffic ? 'monitor.responses_text.2' : 'monitor.state.'.$totals['http_coverage']) }}</small></span>
                </div>
                <div>
                    @foreach($statusColors as $class => $color)
                        @if($class !== 1 || isset($totals['status'][1]))
                            @php($count = $totals['requests'] === null ? __('monitor.no_data') : $format($totals['status'][$class] ?? 0))
                            <button type="button" class="adm-service" data-dialog="monitor-status-{{ $class }}" aria-haspopup="dialog">
                                <i class="adm-dot" style="background:{{ $color }}" aria-hidden="true"></i><strong>{{ $class }}xx</strong>
                                <span>{{ __('monitor.responses_text.'.$class) }}</span><small>{{ $count }}</small><x-ui-icon name="chevron-right" :size="14"/>
                            </button>
                            <x-nova-dialog id="monitor-status-{{ $class }}" :title="$class.'xx · '.__('monitor.responses_text.'.$class)">
                                <p>{{ __('monitor.state.'.$totals['http_coverage']) }}</p><strong>{{ $count }}</strong>
                            </x-nova-dialog>
                        @endif
                    @endforeach
                </div>
            </div>
        </article>
        <article class="card padded">
            <div class="adm-head"><h2>{{ __('monitor.vitals') }}</h2><small>{{ __('admin_nova.ranges.'.$window) }} · p75</small></div>
            @foreach($current['vitals'] as $name => $vital)
                @php($value = $vitalValue($name, $vital['p75']))
                <button type="button" class="adm-event" data-dialog="monitor-vital-{{ $name }}" aria-haspopup="dialog">
                    <span class="adm-icon"><x-ui-icon :name="$vitalIcons[$name]" :size="16"/></span>
                    <span class="adm-caption"><strong>{{ $name }}</strong><small>{{ __('monitor.vital_details.'.$name) }}</small></span>
                    <strong>{{ $value }}</strong><x-ui-icon name="chevron-right" :size="16"/>
                </button>
                <x-nova-dialog id="monitor-vital-{{ $name }}" :title="$name.' · '.__('monitor.vital_details.'.$name)">
                    <div class="stat"><span>{{ __('monitor.samples') }}</span><strong>{{ $format($vital['samples']) }}</strong></div>
                    <p>{{ $value }}</p><p>{{ __('monitor.percentile_note', ['percentile'=>'p75']) }}</p><p>{{ __('monitor.vital_note') }}</p>
                </x-nova-dialog>
            @endforeach
        </article>
    </div>
</div>
