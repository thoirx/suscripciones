{{-- Las versiones aún fuera de catálogo solo se sirven por la ruta administrativa. --}}
@if(isset($visible[$service->id]))
    <x-catalog-mark :service="$service" :size="$size" />
@elseif($version)
    <img class="adm-private-mark adm-mark-{{ $service->slug }}" src="{{ route('admin.services.logos.preview', [$service,$version]) }}" width="{{ $size }}" height="{{ $size }}" alt="" loading="lazy" decoding="async">
@else
    <x-catalog-mark :service="$service" :size="$size" />
@endif
