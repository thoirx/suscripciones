@props(['title' => null])
<x-panel :title="$title" {{ $attributes }}>
    @if (isset($visual))
        <div class="chart-visual" aria-hidden="true">{{ $visual }}</div>
    @endif
    {{ $slot }}
</x-panel>
