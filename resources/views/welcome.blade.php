@extends('layouts.app')

@section('layout', 'landing')
@section('title', __('landing.title'))

@section('meta')
    <meta name="description" content="{{ __('landing.description') }}">
    <link rel="canonical" href="https://zanevspace.es/">
    @unless(app()->environment('production'))<meta name="robots" content="noindex, nofollow">@endunless
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="ZanevSpace">
    <meta property="og:title" content="{{ __('landing.title') }} · ZanevSpace">
    <meta property="og:description" content="{{ __('landing.description') }}">
    <meta property="og:url" content="https://zanevspace.es/">
    <meta property="og:locale" content="{{ app()->getLocale() === 'es' ? 'es_ES' : 'en_GB' }}">
    <meta property="og:locale:alternate" content="{{ app()->getLocale() === 'es' ? 'en_GB' : 'es_ES' }}">
    <meta property="og:image" content="{{ asset('images/branding/icon-512.png') }}">
    <meta property="og:image:alt" content="{{ __('landing.og_image_alt') }}">
    <meta property="og:image:width" content="512">
    <meta property="og:image:height" content="512">
@endsection

@section('content')
<div class="landing">
<header class="landingnav"><x-brand-logo /><nav id="site-nav" aria-label="{{ __('ui.navigation') }}"><a aria-controls="site-nav" href="#funciones">{{ __('fintech.features') }}</a><a href="#como">{{ __('fintech.how') }}</a><a href="#preguntas">{{ __('fintech.faq') }}</a></nav><div class="landright"><x-locale-selector compact />@guest <a class="bt bare" href="{{ route('login') }}">{{ __('fintech.login') }}</a> @endguest <a class="bt primary" href="{{ route($target) }}">{{ auth()->check() ? __('fintech.dashboard') : __('fintech.signup') }}</a></div></header>
 <main id="main" tabindex="-1"><x-page-feedback />
<section class="hero"><div><h1>{{ __('fintech.headline') }}<br><em>{{ __('fintech.control') }}</em></h1><p>{{ __('fintech.lead') }}</p>
 <div class="actions"><a class="bt primary flip" href="{{ route($target) }}"><x-ui-icon name="arrow-right" :size="17" />{{ auth()->check() ? __('fintech.dashboard') : __('fintech.start') }}</a><a class="bt soft" href="{{ route('dashboard') }}"><x-ui-icon name="play" :size="17" />{{ __('fintech.dashboard') }}</a></div></div><x-brand-orbit :marks="$marks" /></section>
 <div class="brandlist"><span><x-catalog-mark :service="$marks['spotify']" :size="31" />Spotify</span><span><x-catalog-mark :service="$marks['netflix']" :size="31" />Netflix</span><span><x-catalog-mark :service="$marks['figma']" :size="31" />Figma</span><span><x-catalog-mark :service="$marks['chatgpt']" :size="31" />ChatGPT</span><span><x-catalog-mark :service="$marks['youtube-premium']" :size="31" />YouTube Premium</span><span><x-catalog-mark :service="$marks['disney-plus']" :size="31" />Disney+</span></div>
 <section id="funciones" class="landsection"><h2>{{ __('fintech.overview') }}</h2><div class="featuregrid">
    <a class="card" href="{{ route('dashboard') }}" style="--h:#47ebc1"><span class="ibox"><x-ui-icon name="chart-pie" :size="24" /></span><h3>{{ __('fintech.clear') }}</h3><p>{{ __('fintech.clear_copy') }}</p><x-ui-icon name="arrow-up-right" :size="18" /></a>
    <a class="card" href="{{ route('calendar') }}" style="--h:#b099fc"><span class="ibox"><x-ui-icon name="calendar-days" :size="24" /></span><h3>{{ __('fintech.calendar') }}</h3><p>{{ __('fintech.calendar_copy') }}</p><x-ui-icon name="arrow-up-right" :size="18" /></a>
    <a class="card" href="{{ route('inbox.index') }}" style="--h:#68a5ff"><span class="ibox"><x-ui-icon name="bell-ring" :size="24" /></span><h3>{{ __('fintech.alerts') }}</h3><p>{{ __('fintech.alerts_copy') }}</p><x-ui-icon name="arrow-up-right" :size="18" /></a></div></section>
 <section id="como" class="landsection"><h2>{{ __('fintech.how_title') }}</h2><div class="steps"><p><b>1</b>{{ __('fintech.step1') }}</p><p><b>2</b>{{ __('fintech.step2') }}</p><p><b>3</b>{{ __('fintech.step3') }}</p></div></section>
 <section id="preguntas" class="landsection"><h2>{{ __('fintech.questions') }}</h2>
    <details><summary>{{ __('fintech.bank') }}<x-ui-icon name="chevron-down" :size="18" /></summary><p>{{ __('fintech.bank_copy') }}</p></details>
    <details><summary>{{ __('fintech.missing') }}<x-ui-icon name="chevron-down" :size="18" /></summary><p>{{ __('fintech.missing_copy') }}</p></details>
    <details><summary>{{ __('fintech.payment') }}<x-ui-icon name="chevron-down" :size="18" /></summary><p>{{ __('fintech.payment_copy') }}</p></details></section></main>
 <div class="footlinks"><x-brand-logo /><a class="more" href="{{ route('catalog.credits') }}">{{ __('fintech.credits') }}<x-ui-icon name="arrow-up-right" :size="16" /></a></div>
</div>
@endsection
