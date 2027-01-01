{{-- Cuatro tarjetas del resumen. Las cantidades llegan de la consulta del titular por moneda. --}}
@props(['metrics', 'currency', 'budget', 'today', 'horizon', 'chart'])
@php
    $list = route('subscriptions.index', ['currency'=>$currency]);
    $rows = [
        'year'=>['chart-no-axes-combined','var(--blue)','annual_forecast',__('dashboard.current_rates'),$list],
        'active'=>['layers','var(--purple)','active',trans_choice('dashboard.category_count',count($metrics['categories'])),route('subscriptions.index',['currency'=>$currency,'status'=>'active'])],
        'total7'=>['calendar-clock','var(--amber)','total7',trans_choice('dashboard.forecast_renewals',count($metrics['week'])),route('calendar',['mode'=>'range','type'=>'renewal'])],
    ];
@endphp
<div class="h-stats">
    <x-monthly-budget-card :budget="$budget" :currency="$currency"/>
    @foreach ($rows as $metric=>[$icon,$color,$label,$description,$destination])
        <a class="card h-stat" href="{{ $destination }}"
           @if ($metric === 'total7') data-dialog="dashboard-week-{{ $currency }}" aria-haspopup="dialog" @endif>
            @if ($metric === 'year')
                <svg class="h-spark" viewBox="0 0 97 55" aria-hidden="true">
                    <defs><linearGradient id="summary-spark-{{ $currency }}" x2="0" y2="1"><stop stop-color="#579aff" stop-opacity=".44"/>
                        <stop offset="1" stop-color="#579aff" stop-opacity="0"/></linearGradient></defs>
                    <path d="M0 39 Q9 48 18 34 T34 28 T48 21 T66 21 T83 15 L93 5 V55 H0Z" fill="url(#summary-spark-{{ $currency }})"/>
                    <path d="M0 39 Q9 48 18 34 T34 28 T48 21 T66 21 T83 15 L93 5" stroke="#77adff" stroke-width="2.3" fill="none"/>
                    <circle cx="93" cy="5" r="3" fill="#77adff"/>
                </svg>
            @elseif ($metric === 'active')
                <span class="h-logo-stack" aria-hidden="true">
                    @foreach ($metrics['active_sample'] as $item)
                        <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="27"/>
                    @endforeach
                    @if ($metrics['active'] > 3)<i>+{{ $metrics['active'] - 3 }}</i>@endif
                </span>
            @else
                <span class="h-bars" aria-hidden="true">
                    @foreach ([12,27,19,32,24,43,33] as $height)<i style="height:{{ $height }}px;opacity:{{ .27+$loop->index*.107 }}"></i>@endforeach
                </span>
            @endif
            <span class="row"><span class="h-tag" style="--c:{{ $color }}"><x-ui-icon :name="$icon" :size="17" /></span>{{ __($metric === 'active' ? 'ui.subscriptions' : 'dashboard.'.$label) }}</span>
            <strong class="tabular-nums" data-metric="{{ $metric }}" data-currency="{{ $currency }}" data-minor-value="{{ $metrics[$metric] }}">
                @if ($metric === 'active'){{ $metrics[$metric] }} <em>{{ __('dashboard.active_suffix') }}</em>
                @else{{ \App\Support\MoneyAmount::display($metrics[$metric],$currency) }}@endif
            </strong>
            <small>{{ $description }}</small>
        </a>
    @endforeach
</div>
<x-nova-dialog :id="'dashboard-week-'.$currency" :title="__('dashboard.total7').' · '.$currency">
    <div class="row between h-week-total">
        <span>{{ trans_choice('dashboard.forecast_renewals', count($metrics['week'])) }}</span>
        <strong>{{ \App\Support\MoneyAmount::display($metrics['total7'], $currency) }}</strong>
    </div>
    @forelse ($metrics['week'] as $row)
        <a class="uprow" data-week-event data-minor-value="{{ $row['item']->amount_minor }}" href="{{ route('subscriptions.show', $row['item']) }}">
            <x-catalog-mark :service="$row['item']->catalogService" :name="$row['item']->name" :size="34" />
            <span class="upname"><b>{{ $row['item']->name }}</b><time datetime="{{ $row['date']->toDateString() }}">{{ $row['date']->locale(app()->getLocale())->isoFormat('LL') }}</time></span>
            <b>{{ \App\Support\MoneyAmount::display($row['item']->amount_minor, $currency) }}</b>
        </a>
    @empty
        <p>{{ __('dashboard.empty_week') }}</p>
    @endforelse
</x-nova-dialog>

@include('budgets.dialog', ['source' => 'dashboard'])
