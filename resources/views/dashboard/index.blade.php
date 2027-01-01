@extends('layouts.app')

@section('title', __('ui.dashboard'))
@section('section', __('ui.dashboard'))

@section('content')
    {{-- Los filtros del resumen siguen en la URL y se conservan al cambiar de divisa u horizonte. --}}
    <div class="nova-overview">
    <header class="pagehead page-head h-head">
        <div><h1>{{ __('dashboard.greeting', ['name'=>$firstName]) }}<span class="mint">.</span></h1><p>{{ __('dashboard.overview_intro') }}</p></div>
        <div class="actions">
            @if (count($groups)>1 || $currencyFilter || $standaloneBudgets)
                <select data-route-select data-dashboard-currency aria-label="{{ __('account.currency') }}">
                    <option value="{{ route('dashboard',['horizon'=>$months,'chart'=>$chartMode]) }}">{{ __('subscriptions.all') }}</option>
                    @foreach ($currencies as $option)
                        <option value="{{ route('dashboard',['horizon'=>$months,'chart'=>$chartMode,'currency'=>$option]) }}" @selected($currencyFilter === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            @endif
            <a class="bt soft export" href="{{ route('dashboard.export', array_filter(['horizon'=>$months,'currency'=>$currencyFilter])) }}"><x-ui-icon name="download" :size="17"/>{{ __('fintech.export') }}</a>
            <a class="bt primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="17"/>{{ __('subscriptions.create') }}</a>
        </div>
    </header>
    @foreach($groups as $currency => $metrics)
        <section class="dashboard-group" aria-labelledby="metrics-{{ $currency }}">
            <h2 class="sr-only" id="metrics-{{ $currency }}">{{ $currency }}</h2>
            <x-metrics :metrics="$metrics" :currency="$currency" :budget="$budgets[$currency]" :today="$today" :horizon="$months" :chart="$chartMode"/>
            <div class="dashgrid reference-charts">
                <x-overview-charts :metrics="$metrics" :currency="$currency" :months="$months" :chart-mode="$chartMode"
                    destination="dashboard" :navigation="$currencyFilter === '' ? [] : ['currency' => $currencyFilter]"/>
                @if($loop->last)
                    @include('dashboard.recent')
                @endif
            </div>
        </section>
    @endforeach
    @if ($standaloneBudgets)
        <div class="h-stats">
            @foreach ($standaloneBudgets as $currency => $budget)
                <x-monthly-budget-card :budget="$budget" :currency="$currency"/>
            @endforeach
        </div>
        @foreach ($standaloneBudgets as $currency => $budget)
            @include('budgets.dialog', ['source' => 'dashboard', 'horizon' => $months, 'chart' => $chartMode])
        @endforeach
    @endif
    @if (! $groups)
        <x-empty-state :title="__('subscriptions.empty')" />
    @endif
    </div>
@endsection
