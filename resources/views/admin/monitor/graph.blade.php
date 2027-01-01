{{-- Cada punto lleva ambos textos de período. Los huecos se mantienen también en la tabla y en el SVG. --}}
@php
    $chartPoints = array_map(fn (array $point) => [
        'label'=>$point['label'], 'priorLabel'=>$point['prior_label'], 'x'=>$point['x'], 'y'=>$point['current']['y'],
        'current'=>$readingLabel($point['current'], $key), 'previous'=>$readingLabel($point['previous'], $key),
    ], $card['points']);
@endphp
<article class="card padded adm-graph" id="monitor-graph-{{ $key }}" data-monitor-graph="{{ $key }}"
    style="--adm-color:{{ $card['color'] }}" @if(! $loop->first) hidden @endif>
    <div class="adm-head"><h2>{{ __('monitor.metrics.'.$key) }}</h2>
        <button type="button" class="adm-data-trigger" data-dialog="monitor-table-{{ $key }}" aria-haspopup="dialog">
            <x-ui-icon name="table-2" :size="15"/>{{ __('admin_nova.view_data') }}
        </button>
    </div>
    <div class="adm-legend">
        <span title="{{ $readingLabel($card['total'], $key) }}"><i class="adm-dot" data-state="{{ $card['total']['state'] }}"></i>
            {{ __('monitor.current') }}<span class="sr-only"> · {{ $readingLabel($card['total'], $key) }}</span></span>
        <span title="{{ $readingLabel($card['prior'], $key) }}"><i></i>
            {{ __('monitor.previous') }}<span class="sr-only"> · {{ $readingLabel($card['prior'], $key) }}</span></span>
    </div>
    <div class="adm-plot">
        <div class="adm-plot-area" role="slider" tabindex="0" aria-label="{{ __('monitor.metrics.'.$key) }}"
            aria-valuemin="1" aria-valuemax="{{ count($chartPoints) }}" aria-valuenow="1"
            aria-valuetext="{{ $chartPoints[0]['label'] }} · {{ $chartPoints[0]['current'] }} · {{ __('monitor.previous') }} · {{ $chartPoints[0]['previous'] }}"
            data-monitor-plot data-points="{{ json_encode($chartPoints, JSON_THROW_ON_ERROR) }}" data-previous="{{ __('monitor.previous') }}">
            @foreach($card['grid'] as $tick)
                <div class="adm-gridline" style="top:{{ 25 * $loop->index }}%"><span>{{ $format($tick) }}</span></div>
            @endforeach
            <svg viewBox="0 0 720 200" preserveAspectRatio="none" aria-hidden="true">
                <defs><linearGradient id="monitor-fill-{{ $key }}" x2="0" y2="1"><stop stop-color="currentColor" stop-opacity=".32"/><stop offset="1" stop-color="currentColor" stop-opacity=".01"/></linearGradient></defs>
                @foreach($card['paths']['current'] as $segment)
                    <path d="{{ $segment['fill'] }}" fill="url(#monitor-fill-{{ $key }})"/>
                @endforeach
                @foreach($card['paths']['previous'] as $segment)
                    <path d="{{ $segment['line'] }}" fill="none" stroke="var(--faint)" stroke-width="1.6" stroke-dasharray="4 5" vector-effect="non-scaling-stroke"/>
                @endforeach
                @foreach($card['paths']['current'] as $segment)
                    <path d="{{ $segment['line'] }}" fill="none" stroke="currentColor" stroke-width="2.8" vector-effect="non-scaling-stroke"/>
                @endforeach
            </svg>
            @foreach($card['points'] as $point)
                @foreach(['previous', 'current'] as $side)
                    @if($point[$side]['y'] !== null)
                        <i class="monitor-point" data-side="{{ $side }}" data-state="{{ $point[$side]['state'] }}"
                            style="left:{{ $point['x'] }}%;top:{{ $point[$side]['y'] }}%" aria-hidden="true"></i>
                    @endif
                @endforeach
            @endforeach
            <div class="adm-hair" hidden><span></span></div>
            <div class="adm-tip" aria-hidden="true" hidden><small></small><strong></strong><span></span></div>
        </div>
        <div class="adm-ticks" aria-hidden="true">
            @foreach($card['points'] as $point)
                <span style="left:{{ $point['x'] }}%">{{ $point['tick'] }}</span>
            @endforeach
        </div>
    </div>
    <x-nova-dialog id="monitor-table-{{ $key }}" :title="__('monitor.metrics.'.$key)">
        <p>{{ __($key === 'visits' ? 'monitor.views_note' : 'monitor.traffic_notes') }}</p>
        <p>{{ __('monitor.comparison_note') }}</p>
        @if($key === 'p95')<p>{{ __('monitor.percentile_note', ['percentile'=>'p95']) }}</p>@endif
        <table class="adm-data monitor-detail">
            <thead><tr>@foreach(['period', 'current', 'previous'] as $heading)<th scope="col">{{ __('monitor.'.$heading) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($chartPoints as $point)
                    <tr><th scope="row">{{ $point['label'] }}</th><td>{{ $point['current'] }}</td>
                        <td><small>{{ $point['priorLabel'] }}</small><br>{{ $point['previous'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </x-nova-dialog>
</article>
