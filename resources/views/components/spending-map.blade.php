{{-- Cada burbuja y su detalle usan los importes conciliados del conjunto del titular. --}}
@props(['map', 'currency'])

<section class="card h-panel h-bubbles" aria-labelledby="spending-map-title">
    <h2 id="spending-map-title">{{ __('analytics.map') }}</h2>
    <p class="muted">{{ __('analytics.map_intro') }}</p>
    @if ($map['items'])
        <div class="h-cloud" style="aspect-ratio:{{ $map['width'] }}/{{ $map['height'] }}">
            @foreach ($map['items'] as $entry)
                @php
                    $id = 'service-map-'.$entry['key'];
                    $amount = \App\Support\MoneyAmount::display($entry['amount'], $currency);
                    $color = config('fintech.categories.'.$entry['slug'], '#59efc2');
                @endphp
                <a class="h-bubble" href="{{ route('subscriptions.show', $entry['entries'][0]['item']) }}" data-dialog="{{ $id }}"
                   aria-controls="{{ $id }}" aria-haspopup="dialog" aria-label="{{ $entry['name'] }} · {{ $amount }}"
                   data-service-key="{{ $entry['key'] }}" data-minor-value="{{ $entry['amount'] }}" data-align="{{ $entry['align'] }}"
                   style="--bubble:{{ $color }};width:{{ $entry['width'] }}%;left:{{ $entry['left'] }}%;top:{{ $entry['top'] }}%">
                    <x-catalog-mark :service="$entry['service']" :name="$entry['name']" :size="32" aria-hidden="true"/>
                    <b>{{ $amount }}</b>
                    <span @class(['h-blow' => $entry['tip_below']]) aria-hidden="true">{{ $entry['name'] }} · {{ $amount }}</span>
                </a>
            @endforeach
        </div>
        @foreach ($map['items'] as $entry)
            <x-nova-dialog :id="'service-map-'.$entry['key']" :title="$entry['name']">
                <div class="nova-month-total">
                    <span>{{ __('subscriptions.monthly_equivalent') }}</span>
                    <strong data-minor-value="{{ $entry['amount'] }}">{{ \App\Support\MoneyAmount::display($entry['amount'], $currency) }}</strong>
                </div>
                @foreach ($entry['entries'] as $row)
                    @php
                        $item = $row['item'];
                    @endphp
                    <a class="nova-month-row" href="{{ route('subscriptions.show', $item) }}" data-minor="{{ $row['amount'] }}">
                        <x-catalog-mark :service="$item->catalogService" :name="$item->name" :size="37" />
                        <span><b>{{ $item->name }}</b><small>{{ $item->plan }}</small></span>
                        <b>{{ \App\Support\MoneyAmount::display($row['amount'], $currency) }}</b>
                        <x-ui-icon name="chevron-right" :size="15" />
                    </a>
                @endforeach
            </x-nova-dialog>
        @endforeach
    @else
        <x-empty-state :title="__('analytics.no_spend')" />
    @endif
</section>
