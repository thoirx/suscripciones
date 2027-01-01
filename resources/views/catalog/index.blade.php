{{-- El catálogo del titular comparte la entrega autorizada de imágenes con el resto de Nova. --}}
@extends('layouts.app')
@section('title', __('nova-list.catalog_title'))

@section('content')
    @php
        $accents = ['netflix' => '#ff5166', 'spotify' => '#38ed8b', 'chatgpt' => '#8de6ed', 'youtube-premium' => '#ff7484',
            'disney-plus' => '#8083ff', 'prime-video' => '#03a9ff', 'figma' => '#aa82ff', 'github' => '#a7c3ff',
            'notion' => '#ccd4ff', 'apple-music' => '#ff7da1', 'claude' => '#ffa95f', 'google-one' => '#74b9ff'];
    @endphp
    <div class="sub-root" data-sub-page="catalogo">
        <header class="pagehead page-head">
            <div><h1>{{ __('nova-list.catalog_title') }}</h1><p>{{ __('nova-list.catalog_intro') }}</p></div>
            <a class="btn primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" />{{ __('catalog.custom') }}</a>
        </header>
        <form id="sub-filters" method="GET" action="{{ route('catalog.index') }}" class="sub-filters card sub-catalog-filter" data-live-filters>
            <label class="sub-search"><x-ui-icon name="search" :size="18" />
                <input type="search" name="q" value="{{ $q }}" maxlength="120" autocomplete="off" placeholder="{{ __('nova-list.search_service') }}" aria-label="{{ __('nova-list.search_service') }}">
            </label>
            <select name="category" aria-label="{{ __('catalog.category') }}">
                <option value="">{{ __('nova-list.categories') }}</option>
                @foreach ($categories as $row)
                    <option value="{{ $row->slug }}" @selected($category === $row->slug)>{{ $row->label() }}</option>
                @endforeach
            </select>
            <select name="order" aria-label="{{ __('nova-list.service_order') }}">
                <option value="popular" @selected($order === 'popular')>{{ __('nova-list.featured') }}</option>
                <option value="az" @selected($order === 'az')>A – Z</option>
            </select>
            <a class="icon-btn sub-icon" href="{{ route('catalog.index') }}" aria-label="{{ __('fintech.reset') }}"><x-ui-icon name="rotate-ccw" :size="17" /></a>
            <noscript><button type="submit" class="btn">{{ __('nova-list.apply') }}</button></noscript>
        </form>
        <div class="sub-cat-header">
            <h2 role="status" data-live-count>{{ trans_choice('nova-list.services', $total) }}</h2>
            <label class="sub-switch-label"><input type="checkbox" name="fresh" value="1" role="switch" form="sub-filters" @checked($fresh)>
                {{ __('nova-list.hide_owned') }}
            </label>
        </div>
        <div id="results" aria-live="polite">
            @if ($total)
                <div class="sub-catalog-grid">
                    @foreach ($services as $item)
                        @php
                            $color = config('fintech.categories.'.$item->category->slug, '#77ced0');
                            $tint = $accents[$item->slug] ?? $color;
                        @endphp
                        <a class="card sub-tile" data-service-slug="{{ $item->slug }}" data-catalog-ordinal="{{ $loop->iteration }}"
                            @if(($loop->iteration - 1) % 30 === 0) id="catalog-page-{{ intdiv($loop->iteration - 1, 30) + 1 }}" @endif
                            style="--sub-tint:{{ $tint }}" href="{{ route('subscriptions.create', ['service'=>$item->slug]) }}"
                            aria-label="{{ __('catalog.choose', ['name'=>$item->name]) }}{{ $owned->has($item->id) ? ' · '.__('nova-list.owned') : '' }}">
                            <div class="row between"><x-catalog-mark :service="$item" :size="52"/><span class="sub-tile-add"><x-ui-icon name="plus" :size="17" /></span></div>
                            <h3>{{ $item->name }}
                                @if ($owned->has($item->id))<span class="sub-owned" title="{{ __('nova-list.owned') }}"><x-ui-icon name="circle-check" :size="14" /></span>@endif
                            </h3>
                            <span class="sub-cat" style="--sub-category:{{ $color }}">{{ $item->category->label() }}</span>
                        </a>
                    @endforeach
                </div>
                <div class="sub-load">
                    <span role="status">{{ __('nova-list.shown', ['visible'=>$services->count(), 'total'=>$total]) }}</span>
                    @if ($next)<a data-catalog-more class="btn" href="{{ $next }}#catalog-page-{{ $page + 1 }}">{{ __('nova-list.load') }}<x-ui-icon name="chevron-down" :size="16" /></a>@endif
                </div>
            @else
                <div class="sub-empty">
                    <div><x-ui-icon name="search" :size="28" /></div><h2>{{ __('catalog.empty') }}</h2><p>{{ __('nova-list.try_again') }}</p>
                    <a class="btn" href="{{ route('catalog.index') }}">{{ __('nova-list.clear') }}</a>
                </div>
            @endif
        </div>
    </div>
@endsection
