{{-- La tarjeta usa el equivalente mensual y sigue disponible para un límite sin cuotas. --}}
@props(['budget', 'currency'])

<a class="card h-stat h-primary" href="{{ route('analytics', ['currency' => $currency]) }}"
   data-dialog="budget-{{ $currency }}" aria-haspopup="dialog" aria-controls="budget-{{ $currency }}"
   data-budget-currency="{{ $currency }}" data-budget-limit="{{ $budget['limit'] }}"
   data-budget-spent="{{ $budget['spent'] }}" data-budget-balance="{{ $budget['excess'] ?: $budget['remaining'] }}">
    <svg class="h-ribbon" viewBox="0 0 310 153" preserveAspectRatio="none" aria-hidden="true">
        <defs><linearGradient id="summary-ribbon-{{ $currency }}"><stop stop-color="#148977" stop-opacity="0"/>
            <stop offset=".45" stop-color="#16c893" stop-opacity=".16"/><stop offset=".8" stop-color="#48ffcb"/>
            <stop offset="1" stop-color="#e6fff6"/></linearGradient></defs>
        @for ($line=0; $line<36; $line++)
            @php($position = $line / 35)
            <path d="M-5 {{127+48*$position}} C65 {{196+24*$position}} 131 {{42+112*$position}} 197 {{88+22*$position}} S279 {{54-90*$position}} 340 {{27-35*$position}}"
                  stroke="url(#summary-ribbon-{{ $currency }})" stroke-width="{{ $position<.1 ? 1.8 : .7 }}" fill="none" opacity="{{ .95-.4*$position }}"/>
        @endfor
    </svg>
    <span class="row"><span class="h-tag" style="--c:var(--mint)"><x-ui-icon name="wallet" :size="17" /></span>{{ __('dashboard.monthly_spend') }}</span>
    <strong class="tabular-nums" data-metric="month" data-currency="{{ $currency }}" data-minor-value="{{ $budget['spent'] }}">
        {{ \App\Support\MoneyAmount::display($budget['spent'], $currency) }}
    </strong>
    <small>
        @if ($budget['limit'] !== null)
            {{ __('budgets.used') }} <b data-budget-percent="{{ $budget['percent'] }}">{{ $budget['percent'] === null ? __('budgets.percent_undefined') : $budget['percent'].'%' }}</b>
        @else
            {{ __('subscriptions.monthly_equivalent') }}
        @endif
    </small>
</a>
