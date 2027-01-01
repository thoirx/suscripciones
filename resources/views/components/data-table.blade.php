{{-- La cabecera conserva sus nombres al cambiar la presentación dentro de su región. --}}
@props(['caption', 'variant' => 'administration'])
<div class="tablebox nova-component nova-table-wrap" data-table-variant="{{ $variant }}" tabindex="0"
     role="region" aria-label="{{ $caption }}">
    <table {{ $attributes->class('data-table tablelarge nova-table') }} role="table">
        <caption class="sr-only">{{ $caption }}</caption>
        {{ $slot }}
    </table>
</div>
