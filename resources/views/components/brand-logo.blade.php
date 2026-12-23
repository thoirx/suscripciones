@props(['context' => 'header', 'symbol' => false, 'link' => true, 'src' => null])
@php
    [$name, $size] = match ($context) {
        'compact' => ['compact.png', 32],
        'mail' => ['mail.png', 56],
        'hero' => ['header.png', 72],
        default => ['header.png', 42],
    };
    $image = $src ?? asset('images/branding/'.$name);
    $destination = $context === 'sidebar' && auth()->check()
        ? (auth()->user()->status === \App\Enums\AccountStatus::Active && auth()->user()->hasVerifiedEmail()
            ? 'dashboard' : 'account.status')
        : 'home';
@endphp
@if ($link)
    <a href="{{ route($destination) }}" {{ $attributes->class('brand') }} @if($symbol) aria-label="{{ __('brand.home') }}" @endif>
@else
    <span {{ $attributes->class('brand') }} @if($symbol) role="img" aria-label="ZanevSpace" @endif>
@endif
    <img src="{{ $image }}" @if(!$src && $context !== 'mail') srcset="{{ asset('images/branding/marca.png') }} 1x" @endif alt="" width="{{ $size }}" height="{{ $size }}" @class(['brand-image', 'brand-image-wide' => $context === 'sidebar'])>
    @unless($symbol)<span aria-hidden="true">Zanev<em>Space</em></span><span class="sr-only">ZanevSpace</span>@endunless
@if ($link)</a>@else</span>@endif
