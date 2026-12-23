@extends('layouts.app')

@section('title', __('ui.admin_catalog'))
@section('section', __('ui.admin_catalog'))

@section('content')
    <header class="pagehead"><div><h1>{{ __('v2.brands') }}</h1><p>{{ __('v2.visibility') }}</p></div>
        <div class="actions">
            @if(app(\App\Services\PrivateCatalog::class)->enabledHere())
                <form action="{{ route('admin.services.visibility') }}" method="POST">
                    @csrf @method('PATCH')
                    <button class="bt primary" name="action" value="all"><x-ui-icon name="eye" :size="17"/>{{ __('v2.show_all') }}</button>
                </form>
            @else
                <a class="bt primary" href="{{ route('admin.services.index') }}"><x-ui-icon name="eye" :size="17"/>{{ __('v2.show_all') }}</a>
            @endif
        </div>
    </header>
    <x-catalog-filters :categories="$categories" :query="$search" :category="$categoryFilter" admin/>
    <x-catalog-results :services="$services" admin/>
    @if($services->hasPages())
        <nav class="flex gap-2" aria-label="{{ __('account.pagination') }}">
            @if($services->previousPageUrl())<a class="button" href="{{ $services->previousPageUrl() }}">{{ __('account.previous') }}</a>@endif
            @if($services->nextPageUrl())<a class="button" href="{{ $services->nextPageUrl() }}">{{ __('account.next') }}</a>@endif
        </nav>
    @endif
    <details class="card pad spaced"><summary>{{ __('catalog.logo_versions') }}</summary>
        <form method="GET" class="filters" action="{{ route('admin.services.index') }}">
            <input type="hidden" name="q" value="{{ $search }}"><input type="hidden" name="category" value="{{ $categoryFilter }}">
            <select name="logo_status" aria-label="{{ __('catalog.logo_versions') }}">
                <option value="">{{ __('subscriptions.all') }}</option>
                @foreach(['pending','approved','withdrawn','superseded'] as $state)
                    <option value="{{ $state }}" @selected($logoStatus===$state)>{{ __('catalog.logo_'.$state) }}</option>
                @endforeach
            </select>
            <button class="bt soft">{{ __('catalog.apply') }}</button>
        </form>
        <form method="POST" action="{{ route('admin.services.logos.batch') }}" class="logo-batch-form">
            @csrf
            <x-data-table :caption="__('catalog.manage_services')">
                <thead><tr>
                    <th scope="col">{{ __('account.name') }}</th>
                    <th scope="col">{{ __('catalog.category') }}</th>
                    <th scope="col">{{ __('account.status') }}</th>
                    <th scope="col">{{ __('catalog.logo_versions') }}</th>
                </tr></thead>
                <tbody>
                    @foreach($services as $item)
                        <tr>
                            <td><a class="service" href="{{ route('admin.services.edit',$item) }}">
                                <x-catalog-mark :service="$item" />{{ $item->name }}
                            </a></td>
                            <td>{{ $item->category->label() }}</td>
                            <td>{{ __('catalog.'.($item->active ? 'enabled' : 'disabled')) }}</td>
                            <td>
                                @foreach($item->logoVersions as $logo)
                                    <label class="logo-selection">
                                        <input type="checkbox" name="selection[]" value="{{ $item->id }}:{{ $logo->id }}:{{ $logo->sha256 }}:{{ $logo->status }}"
                                               aria-label="{{ $item->name }} · {{ __('catalog.logo_'.$logo->status) }} · {{ substr($logo->sha256, 0, 12) }}">
                                        {{ __('catalog.logo_'.$logo->status) }} · <code>{{ substr($logo->sha256, 0, 12) }}</code>
                                    </label>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-data-table>
            <div class="filters logo-batch-controls">
                <label>{{ __('catalog.logo_batch_action') }}
                    <select class="block" name="operation" required>
                        <option value="">{{ __('catalog.logo_choose_operation') }}</option>
                        @foreach(['approve','reject','withdraw','restore'] as $operation)
                            <option value="{{ $operation }}">{{ __('catalog.'.$operation.'_logo') }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('catalog.reference') }}<input class="block" name="reference" maxlength="240" required></label>
                <label class="check"><input name="confirmed" type="checkbox" value="1" required> {{ __('catalog.logo_confirm_selection') }}</label>
                <button class="primary">{{ __('catalog.logo_apply_selection') }}</button>
            </div>
        </form>
    </details>
    <details class="card pad spaced"><summary>{{ __('catalog.manage_categories') }} · {{ __('catalog.new_service') }}</summary>
    <div class="panel-grid">
        <x-panel :title="__('catalog.new_category')">
            <x-catalog-category-form :action="route('admin.categories.store')" />
        </x-panel>
        <x-panel :title="__('catalog.new_service')">
            <x-catalog-service-form :action="route('admin.services.store')" :categories="$categories" />
        </x-panel>
    </div>
    <x-panel :title="__('catalog.manage_categories')">
        @foreach($categories as $category)
            <details>
                <summary>{{ $category->label() }} · {{ __('catalog.'.($category->active ? 'enabled' : 'disabled')) }}</summary>
                <x-catalog-category-form :action="route('admin.categories.update',$category)" :category="$category" />
            </details>
        @endforeach
    </x-panel>
    </details>
@endsection
