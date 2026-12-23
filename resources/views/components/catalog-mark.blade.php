@props(['service'=>null,'name'=>null,'size'=>38])
<span {{ $attributes->class(['logo','l-'.($service?->slug ?? 'custom')]) }} style="--s:{{ $size }}px">
    @if($service?->hasPublishedLogo())
        <img class="catalog-mark" src="{{ route('catalog.logo',$service) }}" alt="" decoding="async">
    @else
        {{ $service?->initials() ?? \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($name ?? 'Z'),0,2)) }}
    @endif
</span>
