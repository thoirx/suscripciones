{{-- El icono es decorativo: el texto y las acciones del estado vacío son traducibles. --}}
@props(['title', 'icon' => 'inbox'])
<div {{ $attributes->class('empty nova-component nova-empty') }}>
    <div class="nova-empty-symbol"><x-ui-icon :name="$icon" :size="24" /></div>
    <p class="empty-title">{{ $title }}</p>
    @if ($slot->isNotEmpty())<div>{{ $slot }}</div>@endif
</div>
