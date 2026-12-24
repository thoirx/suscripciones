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
    @unless($symbol)
        <span aria-hidden="true" style="position: relative;">Zanev<em>Space</em>@if(config('branding.beta_badge'))
            <span data-brand-beta style="position: absolute; top: -.76em; right: -1.84em; transform: rotate(12deg); border-radius: .24em; background: #F5C76A; color: #101722; box-shadow: 0 .14em .35em #10172233; padding: .18em .34em; font-family: inherit; font-size: .38em; font-weight: 800; line-height: 1.1; letter-spacing: 0;">BETA</span>@endif</span>
        <span class="sr-only">ZanevSpace@if(config('branding.beta_badge')) BETA@endif</span>
    @endunless
@if ($link)</a>@else</span>@endif
