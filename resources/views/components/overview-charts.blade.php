{{-- Resumen y Análisis representan la misma previsión y distribución por categoría. --}}
@props(['metrics', 'currency', 'months', 'chartMode', 'destination', 'navigation' => []])

<x-chart-panel class="h-panel h-chart">
    <header class="h-panel-top">
        <h2>{{ __('dashboard.spending_forecast') }}</h2>
        <div class="h-chart-controls">
            <nav class="z-seg dashboard-horizons" aria-label="{{ __('dashboard.horizon') }}">
                @foreach ([3,6,12] as $choice)
                    <a href="{{ route($destination, array_replace($navigation, ['horizon' => $choice, 'chart' => $chartMode])) }}"
                       aria-label="{{ __('dashboard.months',['n'=>$choice]) }}" data-scenario-link data-dashboard-horizon="{{ $choice }}"
                       @if ($months === $choice) aria-current="true" @endif>{{ __('dashboard.horizon_short',['n'=>$choice]) }}</a>
                @endforeach
            </nav>
            <nav class="z-seg dashboard-horizons" aria-label="{{ __('dashboard.spending_forecast') }}">
                @foreach(['line','bars'] as $mode)
                    <a href="{{ route($destination, array_replace($navigation, ['horizon' => $months, 'chart' => $mode])) }}"
                       aria-label="{{ __('v2.'.$mode) }}" data-scenario-link data-chart-mode="{{ $mode }}" @if($mode === $chartMode) aria-current="true" @endif>
                        <x-ui-icon :name="$mode === 'line' ? 'chart' : 'bars'" :size="16" />
                    </a>
                @endforeach
            </nav>
        </div>
    </header>
    <div class="h-chart-caption"><span class="h-dot" aria-hidden="true"></span>{{ __('dashboard.expected_renewals') }}
        <b data-metric="forecast_total" data-currency="{{ $currency }}" data-minor-value="{{ $metrics['forecast_total'] }}">{{ \App\Support\MoneyAmount::display($metrics['forecast_total'], $currency) }}</b>
    </div>
    <x-forecast-line :series="$metrics['forecast']" :currency="$currency" :mode="$chartMode" :events="$metrics['breakdown']" />
</x-chart-panel>
<x-chart-panel class="h-panel h-cats">
    <header class="h-panel-top">
        <h2>{{ __('dashboard.categories') }}</h2>
        <button class="bt ib" type="button" data-dialog="shares-{{ $currency }}" aria-label="{{ __('v2.shares') }}">
            <x-ui-icon name="arrow-up-right" :size="17"/>
        </button>
    </header>
    <p class="muted">{{ __('dashboard.monthly_breakdown') }}</p>
    @php($series = collect($metrics['categories'])->sortByDesc('amount'))
    <x-chart-legend :series="$series" :currency="$currency" :monthly="$metrics['month']" />
    <x-nova-dialog id="shares-{{ $currency }}" :title="__('dashboard.categories').' · '.$currency">
        @foreach($series as $categoryId=>$row)
            <div class="stat"><span>{{ $row['label'] }} · {{ __('dashboard.category_'.$row['scope']) }} #{{ $categoryId }}</span><b>{{ $metrics['month'] ? round($row['amount']*100/$metrics['month'],1) : 0 }}%</b></div>
        @endforeach
    </x-nova-dialog>
</x-chart-panel>
