@extends('layouts.app')

@section('layout', 'identity')

@section('identity')
    <div class="auth">
        <section class="authArt" aria-label="ZanevSpace">
            <x-brand-logo  />
            @php
                $marks = \Illuminate\Support\Facades\Schema::hasTable('catalog_services')
                    ? \App\Models\CatalogService::available()->with('category')->whereIn('slug', ['netflix','spotify','figma','chatgpt','disney-plus','github','prime-video','google-one'])->get()->keyBy('slug')
                    : [];
            @endphp
            <x-brand-orbit :marks="$marks" />
            <div>
                <h2>{{ __('account.identity_heading') }}<br><em>{{ __('account.identity_heading_end') }}</em></h2>

            </div>
        </section>
        <main id="main" class="authSide" tabindex="-1">
            <div class="authbar">
                    <x-brand-logo />
                    <a href="{{ route('home') }}" class="more">{{ __('fintech.webhome') }} <x-ui-icon name="arrow-up-right" :size="14"/></a>
                    <x-locale-selector compact />

            </div>
            <div class="authCard">
                <x-page-feedback />
                @yield('identity-content')
            </div>
        </main>
    </div>
@endsection
