@extends('errors.zs-shell')
@php
    $zsEn = str_starts_with(strtolower((string) app()->getLocale()), 'en');
@endphp
@section('zs-title-es')429 · Demasiados intentos. · ZanevSpace @endsection
@section('zs-title-en')429 · Too many attempts. · ZanevSpace @endsection
@section('zs-content')
      <section class="z-copy" aria-labelledby="zs-title">
        <div class="z-kicker"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/></svg><span>Error 429</span></div>
        <h1 id="zs-title"><span lang="es" @if($zsEn) hidden @endif>Demasiados<br> <em class="z-gradient">intentos.</em></span><span lang="en" @unless($zsEn) hidden @endunless>Too many<br> <em class="z-gradient">attempts.</em></span></h1>
        <p><span lang="es" @if($zsEn) hidden @endif>Has hecho varios intentos en poco tiempo. Espera unos minutos antes de volver a intentarlo.</span><span lang="en" @unless($zsEn) hidden @endunless>You’ve made several attempts in a short time. Wait a few minutes before trying again.</span></p>
        <div class="z-action">
          <a class="z-btn z-main" href="/"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg><span lang="es" @if($zsEn) hidden @endif>Volver al inicio</span><span lang="en" @unless($zsEn) hidden @endunless>Go home</span></a>
          <a class="z-btn" href="/login"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" x2="3" y1="12" y2="12"/></svg><span lang="es" @if($zsEn) hidden @endif>Iniciar sesión</span><span lang="en" @unless($zsEn) hidden @endunless>Sign in</span></a>
        </div>
      </section>
      <div class="z-figure" aria-hidden="true">
        <i class="z-ring"></i><i class="z-ring two"></i><i class="z-ring three"></i>
        <i class="z-spark"></i><i class="z-spark s2"></i><i class="z-spark s3"></i><i class="z-spark s4"></i>
        <i class="z-globe"></i><i class="z-globe small"></i>
        <i class="z-asset c1"></i>
      </div>
@endsection
