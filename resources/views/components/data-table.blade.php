@props(['caption'])
<div class="tablebox" tabindex="0">
    <table {{ $attributes->class('data-table tablelarge') }}>
        <caption class="sr-only">{{ $caption }}</caption>
        {{ $slot }}
    </table>
</div>
