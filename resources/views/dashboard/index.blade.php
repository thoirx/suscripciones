@extends('layouts.app')

@section('title', __('ui.dashboard'))
@section('section', __('ui.dashboard'))

@section('content')
    <header class="pagehead"><div><h1>{{ __('ui.overview') }}</h1><p>{{ __('v2.dashboard_intro') }}</p></div>
    <div class="actions">
        <a class="bt soft export" href="{{ route('subscriptions.export', array_filter(['currency'=>$currencyFilter])) }}"><x-ui-icon name="download" :size="17"/>{{ __('fintech.export') }}</a>
        <a class="bt primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="17"/>{{ __('subscriptions.create') }}</a>
    </div>
    </header>
    @forelse($groups as $currency => $metrics)
        <section class="dashboard-group" aria-labelledby="metrics-{{ $currency }}">
            <h2 class="sr-only" id="metrics-{{ $currency }}">{{ $currency }}</h2>
            <x-metrics :metrics="$metrics" :currency="$currency"/>
            <div class="dashgrid reference-charts">
                <x-chart-panel class="forecast forecast-card">
                    <header class="cardhead">
                        <h2>{{ __('dashboard.forecast') }}</h2>
                        <div class="flex tight">
                            <nav class="seg charttype" aria-label="{{ __('dashboard.forecast') }}">
                                @foreach(['line','bars'] as $mode)
                                    <a @class(['bt','on' => $mode === $chartMode]) href="{{ route('dashboard', array_filter(['horizon'=>$months,'currency'=>$currencyFilter,'chart'=>$mode])) }}" aria-label="{{ __('v2.'.$mode) }}" @if($mode === $chartMode) aria-current="true" @endif>
                                        <x-ui-icon :name="$mode === 'line' ? 'chart' : 'bars'" />
                                    </a>
                                @endforeach
                            </nav>
                            <select class="compact" data-horizon aria-label="{{ __('dashboard.horizon') }}">
                                @foreach([3,6,12] as $choice)
                                    <option value="{{ route('dashboard', array_filter(['horizon'=>$choice,'currency'=>$currencyFilter,'chart'=>$chartMode])) }}" @selected($months===$choice)>{{ __('dashboard.months',['n'=>$choice]) }}</option>
                                @endforeach
                                @if(count($groups)>1 || $currencyFilter)
                                    <optgroup label="{{ __('account.currency') }}">
                                        <option value="{{ route('dashboard',['horizon'=>$months,'chart'=>$chartMode]) }}">{{ __('subscriptions.all') }}</option>
                                        @foreach($currencies as $option)
                                            <option value="{{ route('dashboard',['horizon'=>$months,'chart'=>$chartMode,'currency'=>$option]) }}">{{ $option }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            </select>
                        </div>
                    </header>
                    <div class="forecastTotal"><strong>{{ \App\Support\MoneyAmount::display(array_sum($metrics['forecast']), $currency) }}</strong><span>{{ __('v2.expected_today') }}</span></div>
                    <x-forecast-line :series="$metrics['forecast']" :currency="$currency" :mode="$chartMode" :events="$metrics['breakdown']" />
                </x-chart-panel>
                <x-chart-panel class="categories dashboard-categories">
                    <header class="cardhead">
                        <h2>{{ __('dashboard.categories') }}</h2>
                        <button class="bt ib" data-dialog="shares-{{ $currency }}" aria-label="{{ __('v2.shares') }}"><x-ui-icon name="info" :size="17"/></button>
                    </header>
                    @php
                        $series = collect($metrics['categories'])->sortByDesc('amount');
                        $counts = $series->countBy(fn (array $row) => $row['scope'].':'.$row['label']);
                        $total = $series->sum('amount');
                        $palette = $series->values()->map(fn ($row) => config('fintech.categories.'.$row['slug'], '#77ced0'))->all();
                        $segments = [];
                        $position = 0;
                        foreach ($series->values() as $index => $entry) {
                            if ($entry['amount'] <= 0) continue;
                            $end = $position + 100 * $entry['amount'] / $total;
                            $gap = min(0.66, ($end-$position)/3);
                            $segments[] = $palette[$index % count($palette)]." {$position}% ".($end-$gap)."% , transparent 0 {$end}%";
                            $position = $end;
                        }
                    @endphp
                    <div class="donutbody">
                        <div class="ring" aria-hidden="true" style="--stops:{{ $segments ? implode(', ', $segments) : '#2e3645,#2e3645' }}">
                            <div><strong>{{ \App\Support\MoneyAmount::display($metrics['month'],$currency) }}</strong><span>{{ __('v2.per_month') }}</span></div>
                        </div>
                        <div class="legend">
                            @forelse($series as $categoryId => $row)
                                <a data-category-id="{{ $categoryId }}" href="{{ route('subscriptions.index', ['category'=>$categoryId,'currency'=>$currency,'status'=>'active']) }}">
                                    <span class="cat" style="--cat:{{ $palette[$loop->index % count($palette)] }}">{{ $row['label'] }}@if($series->where('label',$row['label'])->count()>1) · {{ __('dashboard.category_'.$row['scope']) }}@endif @if($counts[$row['scope'].':'.$row['label']] > 1) #{{ $categoryId }}@endif</span>
                                    <b>{{ \App\Support\MoneyAmount::display($row['amount'],$currency) }}</b>
                                </a>
                            @empty
                                <x-empty-state :title="__('dashboard.empty_categories')" />
                            @endforelse
                        </div>
                    </div>
                    <dialog class="m-auto" id="shares-{{ $currency }}" aria-labelledby="shares-title-{{ $currency }}">
                        <header class="cardhead"><h2 id="shares-title-{{ $currency }}">{{ __('dashboard.categories') }} · {{ $currency }}</h2>
                        <form method="dialog"><button autofocus class="bt ib" aria-label="{{ __('v2.close') }}"><x-ui-icon name="close"/></button></form></header>
                        @foreach($series as $categoryId=>$row)
                            <div class="stat"><span>{{ $row['label'] }} · {{ __('dashboard.category_'.$row['scope']) }} #{{ $categoryId }}</span><b>{{ $total ? round($row['amount']*100/$total,1) : 0 }}%</b></div>
                        @endforeach
                    </dialog>
                </x-chart-panel>
                @if($loop->last)
                    @include('dashboard.recent')
                @endif
            </div>
        </section>
    @empty
        <x-empty-state :title="__('subscriptions.empty')" />
    @endforelse
@endsection
