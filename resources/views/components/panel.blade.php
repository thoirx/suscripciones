{{-- La tarjeta comparte la superficie de Nova; el título y el contenido vienen de la vista. --}}
@props(['title' => null])
<section {{ $attributes->class('panel card nova-component nova-card') }}>
    @if ($title)<h2 class="nova-card-title">{{ $title }}</h2>@endif
    {{ $slot }}
</section>
