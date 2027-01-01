@extends('layouts.app')
@section('title', __('admin_brands.title'))
@section('section', __('ui.admin_catalog'))

@section('content')
@php
    $private = app(\App\Services\PrivateCatalog::class);
    $stats = [
        ['boxes', $totalServices, 'services', '#77adff'],
        ['image', count($visible), 'visible_images', '#59efc2'],
        ['eye-off', $totalServices - count($visible), 'hidden_images', '#ffbd75'],
        ['shapes', $categories->count(), 'categories', '#b19aff'],
    ];
    $format = fn (int $number) => number_format($number, 0, '', app()->getLocale() === 'es' ? '.' : ',');
@endphp

{{-- La ficha de marcas conserva cabecera, cuatro totales, buscador y cuadrícula del original. --}}
<div class="adm-page nova-admin-overview nova-admin-users nova-admin-brands" data-admin-brands>
    <header class="pagehead page-head">
        <div>
            <div class="adm-title"><h1>{{ __('admin_brands.title') }}</h1><span class="adm-demo"><x-ui-icon name="flask-conical" :size="13"/>{{ __('admin_nova.platform_data') }}</span></div>
            <p>{{ __('admin_brands.intro') }}</p>
        </div>
        <div class="adm-controls">
            <button type="button" class="adm-btn primary" data-dialog="adm-brand-categories" aria-haspopup="dialog"><x-ui-icon name="shapes" :size="17"/>{{ __('admin_brands.edit_categories') }}</button>
        </div>
    </header>
    <div class="adm-stack">
        <div class="adm-summary">
            @foreach($stats as [$icon, $count, $title, $color])
                <div class="card">
                    <span class="adm-icon" style="--adm-color:{{ $color }}"><x-ui-icon :name="$icon" :size="21"/></span>
                    <div class="adm-caption"><strong>{{ $format($count) }}</strong><small>{{ __('admin_brands.'.$title) }}</small></div>
                </div>
            @endforeach
        </div>
        <article class="card">
            <form class="adm-toolbar" method="GET" action="{{ route('admin.services.index') }}" data-live-filters>
                <label class="adm-search">
                    <x-ui-icon name="search" :size="17"/>
                    <input type="search" name="q" value="{{ $search }}" maxlength="120" placeholder="{{ __('admin_brands.search') }}" aria-label="{{ __('admin_brands.search') }}">
                </label>
                <select name="category" aria-label="{{ __('admin_brands.all_categories') }}">
                    <option value="">{{ __('admin_brands.all_categories') }}</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((int)$categoryFilter === $category->id)>{{ $category->label() }}</option>
                    @endforeach
                </select>
                <select name="visibility" aria-label="{{ __('admin_brands.all_states') }}">
                    <option value="">{{ __('admin_brands.all_states') }}</option>
                    <option value="visible" @selected($visibility === 'visible')>{{ __('admin_brands.visible') }}</option>
                    <option value="hidden" @selected($visibility === 'hidden')>{{ __('admin_brands.hidden') }}</option>
                </select>
                @if($logoStatus)<input type="hidden" name="logo_status" value="{{ $logoStatus }}">@endif
                <a class="adm-btn adm-more" href="{{ route('admin.services.index') }}" aria-label="{{ __('admin_users.reset') }}" title="{{ __('admin_users.reset') }}"><x-ui-icon name="rotate-ccw" :size="17"/></a>
                <noscript><button class="adm-btn" type="submit">{{ __('admin_nova.apply') }}</button></noscript>
            </form>

            <div id="results" aria-live="polite">
                @if($services->isNotEmpty())
                    <div class="adm-brands">
                        @foreach($services as $item)
                            @php($shown = isset($visible[$item->id]))
                            <button type="button" class="adm-brand" data-dialog="adm-brand-{{ $item->id }}" aria-haspopup="dialog" aria-controls="adm-brand-{{ $item->id }}">
                                @include('admin.brand-preview', ['service'=>$item, 'version'=>$shown ? $item->approvedLogo : $item->logoVersions->first(), 'size'=>42])
                                <span class="adm-caption"><strong>{{ $item->name }}</strong><small>{{ $item->category->label() }}</small></span>
                                <span @class(['badge','good'=>$shown,'warn'=>!$shown])>{{ __('admin_brands.'.($shown ? 'visible':'hidden')) }}</span>
                                <x-ui-icon name="chevron-right" :size="18"/>
                            </button>
                        @endforeach
                    </div>
                @else
                    <div class="adm-empty" role="status"><x-ui-icon name="search" :size="23"/><p>{{ __('admin_brands.no_results') }}</p></div>
                @endif
                <nav class="adm-pagination" aria-label="{{ __('account.pagination') }}">
                    <span>{{ __('admin_users.page_count', ['first'=>$format($services->firstItem() ?? 0), 'last'=>$format($services->lastItem() ?? 0), 'total'=>$format($services->total())]) }}</span>
                    @if($services->hasPages())
                        <div>
                            @if($services->previousPageUrl())
                                <a class="adm-btn small" rel="prev" href="{{ $services->previousPageUrl() }}"><x-ui-icon name="chevron-left" :size="15"/>{{ __('account.previous') }}</a>
                            @else
                                <span class="adm-btn small" aria-disabled="true"><x-ui-icon name="chevron-left" :size="15"/>{{ __('account.previous') }}</span>
                            @endif
                            @if($services->nextPageUrl())
                                <a class="adm-btn small" rel="next" href="{{ $services->nextPageUrl() }}"><x-ui-icon name="chevron-right" :size="15"/>{{ __('account.next') }}</a>
                            @else
                                <span class="adm-btn small" aria-disabled="true"><x-ui-icon name="chevron-right" :size="15"/>{{ __('account.next') }}</span>
                            @endif
                        </div>
                    @endif
                </nav>
                @foreach($services as $item)
                    @include('admin.brand-dialog', ['service'=>$item])
                @endforeach
                @include('admin.brand-batch-dialog')
            </div>
        </article>
    </div>

    <x-nova-dialog id="adm-brand-categories" class="adm-brand-modal" :title="__('admin_brands.edit_categories')">
        <div class="adm-dialog">
            @foreach($categories as $category)
                <details>
                    <summary>{{ $category->label() }}</summary>
                    <x-catalog-category-form :action="route('admin.categories.update',$category)" :category="$category" />
                </details>
            @endforeach
            <details><summary>{{ __('catalog.new_category') }}</summary><x-catalog-category-form :action="route('admin.categories.store')" /></details>
            <details><summary>{{ __('catalog.new_service') }}</summary><x-catalog-service-form :action="route('admin.services.store')" :categories="$categories" /></details>
            <a class="adm-link" href="{{ route('admin.services.index',['review'=>1]) }}">{{ __('admin_brands.batch') }}<x-ui-icon name="arrow-up-right" :size="15"/></a>
            @if($private->enabledHere())
                <form action="{{ route('admin.services.visibility') }}" method="POST">
                    @csrf @method('PATCH')
                    <button class="adm-btn" name="action" value="all"><x-ui-icon name="eye" :size="17"/>{{ __('v2.show_all') }}</button>
                </form>
            @endif
        </div>
    </x-nova-dialog>
</div>
@endsection
