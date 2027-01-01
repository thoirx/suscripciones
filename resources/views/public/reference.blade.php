@extends('layouts.app')
@section('title', __('nova-public.gallery_title'))

@section('content')
    {{-- Este índice usa un mapa de rutas fijo. Las referencias sin destino quedan como texto. --}}
    @php
        $pages = __('nova-public.gallery_pages');
        $keys = array_keys($pages);
        $groups = [
            [...array_slice($keys, 0, 6), 'perfil', 'anadir', 'detalle', 'editar'],
            array_slice($keys, 6, 8),
            array_slice($keys, 19, 9),
            array_slice($keys, 28),
        ];
        $destinations = [
            'dashboard'=>'dashboard', 'suscripciones'=>'subscriptions.index', 'calendario'=>'calendar',
            'catalogo'=>'catalog.index', 'notificaciones'=>'inbox.index', 'perfil'=>'profile.edit',
            'anadir'=>'subscriptions.create', 'admin'=>'admin.overview', 'usuarios'=>'admin.users.index',
            'marcas'=>'admin.services.index', 'permisos'=>'admin.permissions.index', 'auditoria'=>'admin.audit.index', 'configuracion'=>'admin.settings.index', 'landing'=>'home',
            'aviso-de-marcas'=>'catalog.trademarks', 'creditos'=>'catalog.credits',
        ];
        $icons = [
            'dashboard'=>['layout-dashboard','#59efc2'], 'suscripciones'=>['layers','#72aaff'],
            'calendario'=>['calendar-days','#b19aff'], 'catalogo'=>['layout-grid','#ffb573'],
            'analisis'=>['chart-no-axes-combined','#65dcea'], 'notificaciones'=>['bell','#f5c76a'],
            'perfil'=>['circle-user-round','#86dda0'], 'anadir'=>['plus','#59efc2'],
            'detalle'=>['file-text','#72aaff'], 'editar'=>['pencil','#72aaff'],
            'admin'=>['gauge','#ff8394'], 'monitor'=>['activity','#52dfb6'],
            'usuarios'=>['users','#67d8f5'], 'marcas'=>['shapes','#f294d1'], 'permisos'=>['shield-check','#8b95ff'],
            'auditoria'=>['scroll-text','#ffbf86'], 'operaciones'=>['server','#72d3dd'], 'configuracion'=>['settings-2','#c0aaff'],
            'landing'=>['house'], 'login'=>['log-in'], 'registro'=>['user-plus'], 'recuperar'=>['key-round'],
            'verificar'=>['mail-check'], 'restablecer'=>['lock-keyhole'], 'estado-cuenta'=>['user-check'],
            'aviso-de-marcas'=>['copyright'], 'creditos'=>['badge-check'],
        ];
    @endphp
    <header class="pagehead">
        <div><h1>{{ __('nova-public.gallery_title') }}</h1><p>{{ __('nova-public.gallery_intro') }}</p></div>
        <a class="bt primary" href="{{ route('home') }}">{{ __('nova-public.gallery_visit') }}<x-ui-icon name="arrow-up-right" /></a>
    </header>
    <div class="z-gallery">
        @foreach ($groups as $group)
            <section class="card z-reference-card">
                <h2>{{ __('nova-public.gallery_groups.'.$loop->index) }}</h2>
                <div class="z-listing">
                    @foreach ($group as $page)
                        @php([$icon, $color] = ($icons[$page] ?? ['triangle-alert']) + [1=>'var(--mint)'])
                        @if (isset($destinations[$page]))
                            <a class="z-opt" href="{{ route($destinations[$page]) }}">
                        @else
                            <div class="z-opt z-reference-only">
                        @endif
                            <span style="--reference-icon: {{ $color }}"><x-ui-icon :name="$icon" /></span>
                            <span>{{ $pages[$page] }}<small>{{ $page }}.html</small></span>
                        @if (isset($destinations[$page]))
                                <x-ui-icon name="arrow-up-right" :size="15" />
                            </a>
                        @else
                            </div>
                        @endif
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
@endsection
