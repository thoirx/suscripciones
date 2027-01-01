{{-- El llamador conserva el tipo, el destino y el texto de cada acción. --}}
@props(['variant' => null, 'href' => null, 'type' => 'button', 'iconOnly' => false])
@php
    $classes = ['nova-component', $iconOnly ? 'nova-icon-button' : 'nova-button', $variant];
@endphp
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
