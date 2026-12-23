@extends('layouts.app')

@section('title', __('catalog.credits'))
@section('section', __('catalog.title'))

@section('content')
    <header class="pagehead">
        <div><h1>{{ __('catalog.credits') }}</h1><p>{{ __('catalog.credits_intro') }}</p></div>
    </header>
    <x-panel>
        @forelse($credits as $credit)
            <section class="service credit-row">
                <x-catalog-mark :service="$credit['service']" />
                <div>
                    <h2>{{ $credit['service']->name }}</h2>
                    <p>{{ __('catalog.credits_author', ['name' => $credit['author']]) }}</p>
                    <p>{{ __('catalog.credits_changes') }}</p>
                    <a class="text-accent underline" href="{{ $credit['source'] }}" rel="noreferrer">{{ __('catalog.credits_original') }}</a>
                    · <a class="text-accent underline" href="{{ $credit['license'] }}" rel="noreferrer">CC BY-SA 4.0</a>
                    · <a class="text-accent underline" href="{{ route('catalog.logo', $credit['service']) }}">{{ __('catalog.credits_png') }}</a>
                </div>
            </section>
        @empty
            <x-empty-state :title="__('catalog.credits_empty')" />
        @endforelse
    </x-panel>
@endsection
