{{-- Blade fija los valores en unidades menores. Solo las coordenadas del dibujo usan divisiones de escala. --}}
@props(['series','currency','mode','events'])
@php
    $length = count($series);
    $bar = $mode === 'bars';
    $height = 188;
    $distance = 560 / ($length - 1);
    $factor = 10 ** \App\Support\MoneyAmount::scale($currency);
    $block = 40 * $factor;
    $top = max($block, (int) ceil(max($series) / $block) * $block);
    $points = array_map(fn (int $minor) => $height - $height * $minor / $top, array_values($series));
    $default = $length === 12 ? 4 : max(1, array_search(min($points), $points, true));
    $path = 'M0 '.$points[0];
    for ($i=1; $i<$length; $i++) {
        $x = $i * $distance;
        $path .= ' C'.($x - .57 * $distance).' '.$points[$i-1].' '.($x - .43 * $distance).' '.$points[$i].' '.$x.' '.$points[$i];
    }
    // La escala usa el símbolo corto después de la cifra, como las dos referencias.
    $axisSymbol = match ($currency) {
        'EUR' => '€', 'GBP' => '£', 'JPY' => '¥',
        'USD', 'CAD', 'AUD', 'MXN' => '$', 'BRL' => 'R$', default => $currency,
    };
@endphp
<div @class(['h-plot','is-bar'=>$bar,'h-r12'=>$length === 12]) data-forecast-plot data-mode="{{ $mode }}" data-currency="{{ $currency }}">
    @foreach (range(0, 4) as $tick)
        <div class="h-gridline" style="top:{{ $tick * 25 }}%" aria-hidden="true">
            <span>{{ (int) round($top * (4 - $tick) / (4 * $factor)) }} {{ $axisSymbol }}</span>
        </div>
    @endforeach
    <div class="h-series">
        @unless ($bar)
            <svg class="h-chartsvg" viewBox="0 0 560 188" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <defs><linearGradient id="forecast-area-{{ $currency }}" x2="0" y2="1">
                    <stop stop-color="#32eab2" stop-opacity=".37"/><stop offset="1" stop-color="#31daab" stop-opacity=".017"/>
                </linearGradient></defs>
                <path d="{{ $path }} L560 188 H0 Z" fill="url(#forecast-area-{{ $currency }})"/>
                <path d="{{ $path }}" fill="none" stroke="#56f3c2" stroke-width="3" vector-effect="non-scaling-stroke" stroke-linecap="round"/>
            </svg>
        @endunless
        @foreach ($series as $month=>$amount)
            @php
                $period = \Carbon\CarbonImmutable::parse($month.'-01')->locale(app()->getLocale());
                $formatted = \App\Support\MoneyAmount::display($amount, $currency);
                $charges = trans_choice('dashboard.forecast_charges', count($events[$month]));
                $label = \Illuminate\Support\Str::ucfirst($period->isoFormat('MMMM YYYY'));
                $short = \Illuminate\Support\Str::ucfirst(rtrim($period->isoFormat('MMM'), '.'));
                $id = 'month-'.$currency.'-'.$month;
            @endphp
            <button type="button" class="h-point" aria-haspopup="dialog" aria-controls="{{ $id }}" data-dialog="{{ $id }}"
                    aria-label="{{ $label }} · {{ $formatted }} · {{ $charges }}" data-value="{{ $amount }}"
                    data-period="{{ $month }}" @if ($loop->index === $default) data-chart-default @endif
                    style="--top:{{ 100*$points[$loop->index]/$height }}%;left:{{ 100*$loop->index/($length-1) }}%;--w:{{ 100/$length }}%">
                <i aria-hidden="true"></i><span class="h-axis" aria-hidden="true">{{ $short }}</span>
                <span class="h-tip" aria-hidden="true" hidden>
                    <span>{{ \Illuminate\Support\Str::ucfirst($period->isoFormat('MMMM')) }} · {{ $charges }}</span><b>{{ $formatted }}</b>
                </span>
            </button>
        @endforeach
    </div>
</div>
@foreach ($series as $month=>$amount)
    @php
        $id = 'month-'.$currency.'-'.$month;
        $label = \Illuminate\Support\Str::ucfirst(\Carbon\CarbonImmutable::parse($month.'-01')
            ->locale(app()->getLocale())->isoFormat('MMMM YYYY'));
    @endphp
    <x-nova-dialog :id="$id" :title="$label">
        <div class="nova-month-total">
            <span>{{ trans_choice('dashboard.forecast_renewals', count($events[$month])) }}</span>
            <strong data-minor-value="{{ $amount }}">{{ \App\Support\MoneyAmount::display($amount, $currency) }}</strong>
        </div>
        @forelse ($events[$month] as $row)
            @php($item = $row['item'])
            @php($date = $row['date']->locale(app()->getLocale()))
            <a class="nova-month-row" href="{{ route('subscriptions.show',$item) }}" data-minor="{{ $item->amount_minor }}">
                <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="37" />
                <span><b>{{ $item->name }}</b><small>@if($item->plan){{ $item->plan }} · @endif<time datetime="{{ $date->toDateString() }}">{{ $date->isoFormat('D MMM') }}</time></small></span>
                <b>{{ \App\Support\MoneyAmount::display($item->amount_minor,$currency) }}</b>
                <x-ui-icon name="chevron-right" :size="15" />
            </a>
        @empty
            <x-empty-state :title="__('dashboard.empty_month')" class="nova-month-empty" />
        @endforelse
    </x-nova-dialog>
@endforeach
