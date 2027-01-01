@extends('layouts.app')

@section('title', __('budgets.analytics'))
@section('section', __('budgets.analytics'))

@section('content')
    <div class="nova-budget-analytics nova-overview">
        <header class="pagehead page-head h-head">
            <div><h1>{{ __('budgets.analytics') }}</h1><p>{{ __('budgets.analytics_intro') }}</p></div>
            <div class="actions">
                <select id="h-currency" data-route-select aria-label="{{ __('account.currency') }}">
                    @foreach ($currencies as $option)
                        <option value="{{ route('analytics', ['currency' => $option, 'horizon' => $months, 'chart' => $chartMode, 'saving' => $saving]) }}" @selected($currency === $option)>{{ $option }}</option>
                    @endforeach
                </select>
                <a class="bt soft export" href="{{ route('dashboard.export', ['currency' => $currency, 'horizon' => $months]) }}">
                    <x-ui-icon name="download" :size="16"/>{{ __('fintech.export') }}
                </a>
                <a class="bt primary" href="{{ route('profile.budgets') }}" data-dialog="budget-{{ $currency }}"
                   aria-controls="budget-{{ $currency }}" aria-haspopup="dialog"><x-ui-icon name="target" :size="17"/>{{ __('budgets.adjust') }}</a>
            </div>
        </header>
        <div class="h-grid">
            <x-spending-map :map="$spendingMap" :currency="$currency"/>
            <div class="h-right">
                <section class="card h-panel h-target" aria-labelledby="budget-title"
                    data-budget-currency="{{ $currency }}" data-budget-limit="{{ $budget['limit'] }}" data-budget-spent="{{ $budget['spent'] }}">
                    <div class="between">
                        <h2 id="budget-title">{{ __('budgets.monthly') }}</h2>
                        <span @class(['h-tag', 'budget-over' => $budget['excess'] > 0])><x-ui-icon name="target" :size="18"/></span>
                    </div>
                    <div class="h-target-amount">
                        <strong>{{ \App\Support\MoneyAmount::display($budget['spent'], $currency) }}</strong>
                        @if ($budget['limit'] !== null) / {{ \App\Support\MoneyAmount::display($budget['limit'], $currency) }} @endif
                    </div>
                    @if ($budget['limit'] === null)
                        <p class="budget-neutral">{{ __('budgets.not_set') }}</p>
                    @else
                        <progress @class(['h-progress', 'budget-over' => $budget['excess'] > 0]) max="100" value="{{ $budget['progress'] }}"
                            aria-label="{{ __('budgets.used') }} · {{ $currency }}"></progress>
                        <div class="between">
                            <span>@include('budgets.balance')</span>
                            <b data-budget-percent="{{ $budget['percent'] }}">{{ $budget['percent'] === null ? __('budgets.percent_undefined') : $budget['percent'].'%' }}</b>
                        </div>
                    @endif
                </section>
                <x-savings-scenario :scenarios="$scenarios" :saving="$saving" :currency="$currency"
                    :months="$months" :chart-mode="$chartMode"/>
            </div>
            <x-overview-charts :metrics="$metrics" :currency="$currency" :months="$months" :chart-mode="$chartMode"
                destination="analytics" :navigation="['currency' => $currency, 'saving' => $saving]"/>
        </div>
        @include('budgets.dialog', ['source' => 'analytics', 'horizon' => $months, 'chart' => $chartMode])
    </div>
@endsection
