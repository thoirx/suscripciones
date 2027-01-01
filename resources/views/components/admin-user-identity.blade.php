{{-- Los nombres largos pueden partirse sin empujar el botón de gestión en móvil. --}}
@props(['account'])
@php
    $initials = collect(preg_split('/\s+/u', trim($account->name)))->take(3)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $color = ['#77adff', '#55cdef', '#b19aff', '#ffbd75', '#ff8394'][$account->id % 5];
@endphp
<div class="adm-person">
    <span class="adm-avatar" aria-hidden="true" style="--adm-color:{{ $color }}">{{ $initials }}</span>
    <span class="adm-caption"><strong>{{ $account->name }}</strong><small>{{ $account->email }}</small></span>
</div>
