@props(['title'])
<div {{ $attributes->class('empty') }}>
    <p class="empty-title">{{ $title }}</p>
    @if ($slot->isNotEmpty())<div>{{ $slot }}</div>@endif
</div>
