{{-- Agenda y diálogo leen la misma fila. El precio registrado puede ser de otra divisa que la cuota actual. --}}
@php
    $item = $event['item'];
    $label = __('calendar.'.$event['type']);
    $amount = $event['amount'] !== null && $event['currency']
        ? \App\Support\MoneyAmount::display($event['amount'], $event['currency'])
        : __('calendar.amount_unknown');
@endphp
<a @class(['h-pay', 'h-hist-row' => $event['type'] === 'estimate', 'h-paid-row' => $event['type'] === 'payment'])
   href="{{ route('subscriptions.show', $item) }}" data-calendar-event="{{ $event['type'] }}"
   data-date="{{ $date->toDateString() }}" data-currency="{{ $event['currency'] }}" data-minor="{{ $event['amount'] }}">
    @unless ($dialog)
        <time class="h-datebox" datetime="{{ $date->toDateString() }}"><b>{{ $date->format('d') }}</b>{{ rtrim($date->isoFormat('MMM'), '.') }}</time>
    @endunless
    <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="37" aria-hidden="true"/>
    <span>
        <b>{{ $item->name }}</b>
        @if (in_array($event['type'], ['renewal', 'estimate'], true))
            @if ($item->plan)<small>{{ $item->plan }}</small>@endif
            <span class="sr-only">{{ $label }}</span>
        @else
            <small>@if($item->plan){{ $item->plan }} · @endif{{ $label }}</small>
        @endif
    </span>
    @unless ($dialog)
        <span class="h-ag-date">{{ \Illuminate\Support\Str::ucfirst($date->isoFormat(app()->getLocale() === 'es' ? 'dddd D [de] MMMM' : 'dddd D MMMM')) }}</span>
    @endunless
    <b>{{ $amount }}</b><x-ui-icon name="chevron-right" :size="16"/>
</a>
