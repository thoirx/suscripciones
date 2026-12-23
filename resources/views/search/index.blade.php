@extends('layouts.app')
@section('title', __('v2.search_heading'))
@section('content')
    <header class="pagehead"><h1>{{ __('v2.search_heading') }}</h1></header>
    <form method="GET" action="{{ route('search.index') }}" class="filters" data-search-results>
        <label class="sr-only" for="workspace-query">{{ __('catalog.search') }}</label>
        <input id="workspace-query" type="search" name="q" value="{{ $q }}" maxlength="120" placeholder="{{ __('v2.search_hint') }}" autofocus>
        <button class="bt primary" type="submit">{{ __('catalog.apply') }}</button>
    </form>
    @if($q !== '' && !collect($groups)->contains(fn ($group) => $group->isNotEmpty()))
        <x-empty-state :title="__('v2.no_results')" />
    @endif
    @foreach($groups as $title => $results)
        @if($results->isNotEmpty())
            <x-panel :title="__($title)" class="spaced">
                <ul class="search-results">
                    @foreach($results as $result)
                        <li><a class="finderitem" data-search-result href="{{ $result['url'] }}">
                            @isset($result['service'])<x-catalog-mark :service="$result['service']" :size="29" />@endisset
                            @isset($result['icon'])<x-ui-icon :name="$result['icon']" />@endisset
                            {{ $result['title'] }}
                            @isset($result['price'])<small>{{ $result['price'] }}</small>@endisset
                            @if($title==='catalog.title')<small>{{ __('fintech.add') }}</small>@endif
                        </a></li>
                    @endforeach
                </ul>
            </x-panel>
        @endif
    @endforeach
@endsection
