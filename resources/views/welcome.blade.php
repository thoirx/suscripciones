@extends('public.shell')
@section('public_home', '1')

@section('title', __('landing.title'))

@section('meta')
    {{-- Bootstrap invisible para la portada pública. La captura permanece desactivada por entorno. --}}
    @if(config('monitor.enabled') && config('monitor.vital_sample_percent') > 0)
        <meta name="monitor-vitals" content="{{ route('monitor.vitals', absolute: false) }}"
            data-percent="{{ min(100, config('monitor.vital_sample_percent')) }}" data-token="{{ csrf_token() }}">
    @endif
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

@section('public.content')
    {{-- La órbita y los ejemplos usan importes en céntimos y no dependen de la sesión. --}}
    @php($total = array_sum(array_column($examples, 'amount')))
    <section class="pub-hero pub-limit">
        <div class="pub-pitch">
            <div class="pub-eyebrow"><span class="pub-dash"></span>{{ __('nova-public.manager') }}</div>
            <h1>{{ __('nova-public.headline') }}<br><em>{{ __('nova-public.control') }}</em></h1>
            <p>{{ __('nova-public.lead') }}</p>
            <div class="pub-buttons">
                <a class="btn primary" href="{{ route($target) }}">{{ auth()->check() ? __('fintech.dashboard') : __('nova-public.start') }}<x-ui-icon name="arrow-right" :size="17" /></a>
                <a class="btn pub-altbtn" href="{{ route('demo.show', ['language'=>app()->getLocale()]) }}"><x-ui-icon name="circle-play" :size="20" />{{ __('nova-public.demo') }}</a>
            </div>
            <div class="pub-reassure"><x-ui-icon name="shield-check" :size="16" />{{ __('nova-public.reassure') }}</div>
        </div>
        <div class="pub-sky">@include('public.orbit')</div>
    </section>
    <section class="pub-band pub-limit" id="funciones">
        @foreach (__('nova-public.features_cards') as [$heading, $copy])
            <div class="pub-feature">
                <span class="pub-cue"><x-ui-icon :name="['chart-no-axes-combined', 'calendar-days', 'bell-ring'][$loop->index]" :size="21" /></span>
                <h2>{{ $heading }}</h2>
                <p>{{ $copy }}</p>
                @if ($loop->first)
                    <div class="pub-chart" aria-hidden="true">
                        <div><strong>{{ \App\Support\MoneyAmount::display($total, 'EUR') }}</strong><small>{{ __('nova-public.months_sample') }}</small></div>
                        <svg viewBox="0 0 200 68" preserveAspectRatio="none" fill="none">
                            <defs><linearGradient id="pub-chart" x1="0" x2="0" y1="0" y2="1"><stop stop-color="#59efc2" stop-opacity=".38"/><stop offset="1" stop-color="#59efc2" stop-opacity="0"/></linearGradient>
                                <path id="pub-linegraph" d="M1 56C19 56 19 27 37 32S62 50 75 40S92 12 111 19S126 41 143 35S175 4 196 6"/></defs>
                            <path d="M1 56C19 56 19 27 37 32S62 50 75 40S92 12 111 19S126 41 143 35S175 4 196 6V68H1Z" fill="url(#pub-chart)"/>
                            <use href="#pub-linegraph" stroke="#59efc2" stroke-width="2.4"/><circle cx="196" cy="6" r="4" fill="#59efc2"/>
                        </svg>
                    </div>
                @elseif ($loop->index === 1)
                    <div class="pub-week" aria-hidden="true">
                        @foreach (explode(' ', __('nova-public.week')) as $day)
                            <span><small>{{ $day }}</small>
                                @if ($loop->iteration === 3 || $loop->iteration === 6)
                                    @php($slug = $loop->iteration === 3 ? 'netflix' : 'spotify')
                                    <x-catalog-mark :service="$marks->get($slug)" :name="$examples[$slug]['name']" :size="25" />
                                @else
                                    {{ $loop->iteration }}
                                @endif
                            </span>
                        @endforeach
                    </div>
                @else
                    <div class="pub-note" aria-hidden="true">
                        <x-catalog-mark :service="$marks->get('chatgpt')" name="ChatGPT" :size="35" />
                        <div><strong>ChatGPT</strong><small>{{ __('nova-public.tomorrow') }}</small></div>
                        <b>{{ \App\Support\MoneyAmount::display($examples['chatgpt']['amount'], 'EUR') }}</b>
                    </div>
                @endif
            </div>
        @endforeach
    </section>
    <section class="pub-walk pub-limit" id="como">
        <div class="pub-eyebrow"><span class="pub-dash"></span>{{ __('nova-public.how') }}</div>
        <h2>{{ __('nova-public.steps_title') }}</h2>
        <div class="pub-how">
            @foreach (__('nova-public.steps') as [$heading, $copy])
                <a href="{{ route('demo.show', ['language'=>app()->getLocale()]) }}#{{ ['services','billing','reminders'][$loop->index] }}">
                    <span>0{{ $loop->iteration }}</span><x-ui-icon name="arrow-up-right" :size="21" />
                    <h3>{{ $heading }}</h3><p>{{ $copy }}</p>
                </a>
            @endforeach
        </div>
    </section>
    <section id="preguntas" class="pub-faq pub-limit">
        <div><h2>{{ __('nova-public.faq_title') }}</h2>
            <a class="btn ghost" href="{{ route('demo.show', ['language'=>app()->getLocale()]) }}">{{ __('nova-public.try_demo') }}<x-ui-icon name="arrow-up-right" :size="17" /></a>
        </div>
        <div>
            @foreach (__('nova-public.faq_items') as [$question, $answer])
                <details><summary>{{ $question }}<x-ui-icon name="plus" :size="21" /></summary><p>{{ $answer }}</p></details>
            @endforeach
        </div>
    </section>
@endsection
