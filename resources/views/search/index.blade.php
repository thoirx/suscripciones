{{-- Nota de aprendizaje.
Presenta las páginas y registros hallados dentro de los permisos del titular.
--}}@extends('layouts.app')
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
                        <li>@include('search.result', ['quick' => false])</li>
                    @endforeach
                </ul>
            </x-panel>
        @endif
    @endforeach
@endsection
