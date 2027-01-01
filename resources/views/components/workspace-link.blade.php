{{-- Cada enlace usa un nombre y un destino de servidor, también cuando el menú solo muestra iconos. --}}
@props(['item'])
@php([$destination, $icon, $label, $color, $pattern, $count] = $item)
<a class="z-link" style="--ic:{{ $color }}" href="{{ route($destination) }}"
    title="{{ __($label) }}" aria-label="{{ __($label) }}{{ $count ? ' · '.$count : '' }}"
    @if (request()->routeIs($pattern)) aria-current="page" @endif>
    <x-ui-icon :name="$icon" />
    <span>{{ __($label) }}</span>
    @if ($count)
        <span @class(['z-count','bright' => $destination === 'inbox.index']) data-workspace-count>{{ $count }}</span>
    @endif
</a>
