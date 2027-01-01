{{-- La tabla de resultados la calcula PHP. El deslizador solo presenta el caso elegido. --}}
@props(['scenarios', 'saving', 'currency', 'months', 'chartMode'])

<section class="card h-panel h-sim" aria-labelledby="savings-title">
    <h2 id="savings-title">{{ __('analytics.savings') }}</h2>
    <p class="muted">{{ __('analytics.savings_intro') }}</p>
    <div class="between">
        <output id="h-save" for="h-slide" aria-live="polite" aria-label="{{ __('analytics.annual_savings') }}"
                data-minor-value="{{ $scenarios[$saving]['minor'] }}">{{ $scenarios[$saving]['display'] }}</output>
        <span>{{ __('analytics.per_year') }}</span>
        <b id="h-rate" aria-hidden="true">{{ $saving }}%</b>
    </div>
    <form method="get" action="{{ route('analytics') }}">
        <input type="hidden" name="currency" value="{{ $currency }}">
        <input type="hidden" name="horizon" value="{{ $months }}">
        <input type="hidden" name="chart" value="{{ $chartMode }}">
        <input type="range" min="0" max="100" step="5" value="{{ $saving }}" id="h-slide" name="saving"
               data-savings="{{ json_encode((object) $scenarios, JSON_THROW_ON_ERROR) }}"
               aria-label="{{ __('analytics.savings_rate') }}" aria-valuetext="{{ $saving }}%">
        <noscript><button class="bt small" type="submit">{{ __('analytics.apply') }}</button></noscript>
    </form>
</section>
