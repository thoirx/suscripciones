@props(['marks' => []])
<div class="orbit" aria-hidden="true">
    <div class="orb o1"></div><div class="orb o2"></div><div class="orb o3"></div>
    <img class="core" src="{{ asset('images/branding/marca.png') }}" alt="">
    @foreach ([
        ['netflix',37,12,70], ['spotify',78,19,66], ['figma',17,39,56], ['chatgpt',83,55,78],
        ['disney-plus',14,73,56], ['github',68,86,56], ['prime-video',42,82,62], ['google-one',54,27,42],
    ] as [$slug, $left, $top, $size])
        @isset($marks[$slug])
            <div class="sat" style="left:{{ $left }}%;top:{{ $top }}%;animation-delay:-{{ $loop->index * .86 }}s;--size:{{ $size }}">
                <x-catalog-mark :service="$marks[$slug]" :size="$size" />
            </div>
        @endisset
    @endforeach
</div>
