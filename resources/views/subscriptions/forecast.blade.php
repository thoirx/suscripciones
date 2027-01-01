{{-- Laravel entrega doce importes en la moneda de la suscripción. El cliente actualiza texto y altura. --}}
<div class="sub-forecast" data-forecast @if(! $forecast) hidden @endif>
    <div class="row between"><b>{{ __('nova-lifecycle.forecast_months') }}</b><strong data-forecast-total>{{ $forecast['total'] ?? '—' }}</strong></div>
    <div class="sub-bars" role="group" aria-label="{{ __('nova-lifecycle.forecast_description') }}">
        @foreach ($forecast['months'] ?? array_fill(0, 12, null) as $month)
            @php($caption = $month ? $month['label'].' · '.$month['amount'] : '')
            <button type="button" class="sub-col" data-forecast-month aria-label="{{ $caption }}" data-caption="{{ $caption }}">
                <span><i style="height:{{ $month['height'] ?? 0 }}%" aria-hidden="true"></i></span><b aria-hidden="true">{{ $month['initial'] ?? '' }}</b>
            </button>
        @endforeach
    </div>
</div>
