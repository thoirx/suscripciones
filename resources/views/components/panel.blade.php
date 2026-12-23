@props(['title' => null])
<section {{ $attributes->class('panel card') }}>
    @if ($title)<header class="sectionhead"><h2>{{ $title }}</h2></header>@endif
    {{ $slot }}
</section>
