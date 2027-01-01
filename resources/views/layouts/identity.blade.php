@extends('public.shell')

@section('public-identity', request()->routeIs('login') ? 'login' : 'auth')

@section('public.content')
    {{-- Comparte la cabecera pública, el arte y la tarjeta con los seis estados de identidad. --}}
    @php
        $examples = \App\Http\Controllers\HomeController::EXAMPLES;
        $marks = \Illuminate\Support\Facades\Schema::hasTable('catalog_services')
            ? \App\Models\CatalogService::available()->with('category')->whereIn('slug', array_keys($examples))->get()->keyBy('slug')
            : collect();
        $total = array_sum(array_column($examples, 'amount'));
    @endphp
    <div class="pub-authbody pub-limit">
        <div class="pub-authart">
            @include('public.orbit', ['decoration' => true])
            <h2>{{ __('nova-public.identity.art_title') }}</h2>
            <p>{{ __('nova-public.identity.art_copy') }}</p>
        </div>
        <section class="pub-authcard" aria-labelledby="identity-title">
            @yield('identity-content')
        </section>
    </div>
@endsection
