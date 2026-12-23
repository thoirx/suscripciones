@extends('layouts.app')
@section('title', __('v2.catalogue'))
@section('content')
    <div class="pagehead">
        <div><h1>{{ __('v2.catalogue') }}</h1><p>{{ __('v2.choose') }}</p></div>
        <div class="actions">
            <a class="bt primary" data-new-subscription href="{{ route('subscriptions.create') }}"><x-ui-icon name="plus" :size="17"/>{{ __('catalog.custom') }}</a>
        </div>
    </div>
    <x-catalog-filters :categories="$categories" :query="$q" :category="$category"/>
    <x-catalog-results :services="$services"/>
@endsection
