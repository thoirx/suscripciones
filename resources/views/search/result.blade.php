{{-- La página y el diálogo comparten los destinos validados por el controlador. --}}
<a class="{{ $quick ? 'z-opt' : 'finderitem' }}" data-search-result href="{{ $result['url'] }}">
    @if (isset($result['service']) || ($quick && $title === 'ui.subscriptions'))
        <x-catalog-mark :service="$result['service'] ?? null" :name="$result['title']" :size="$quick ? 26 : 29" />
    @endif
    @isset ($result['icon'])<x-ui-icon :name="$result['icon']" />@endisset
    @if ($quick)<span>@endif
        {{ $result['title'] }}
        @isset ($result['price'])<small>{{ $result['price'] }}</small>@endisset
        @if ($title === 'catalog.title')<small>{{ __('fintech.add') }}</small>@endif
    @if ($quick)</span>@endif
    @if ($quick)<x-ui-icon name="arrow-up-right" :size="15" class="z-result-arrow" />@endif
</a>
