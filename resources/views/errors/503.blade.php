@extends('errors.zs-shell')
@php
    $zsEn = str_starts_with(strtolower((string) app()->getLocale()), 'en');
@endphp
@section('zs-title-es')503 · Servicio no disponible. · ZanevSpace @endsection
@section('zs-title-en')503 · Service unavailable. · ZanevSpace @endsection
@section('zs-content')
      <section class="z-copy" aria-labelledby="zs-title">
        <div class="z-kicker"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg><span>Error 503</span></div>
        <h1 id="zs-title"><span lang="es" @if($zsEn) hidden @endif>Servicio no<br> <em class="z-gradient">disponible.</em></span><span lang="en" @unless($zsEn) hidden @endunless>Service<br> <em class="z-gradient">unavailable.</em></span></h1>
        <p><span lang="es" @if($zsEn) hidden @endif>ZanevSpace no está disponible en este momento. Intenta acceder de nuevo en unos minutos.</span><span lang="en" @unless($zsEn) hidden @endunless>ZanevSpace is temporarily unavailable. Please try again in a few minutes.</span></p>
        <div class="z-action">
          <a class="z-btn z-main" href="/"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg><span lang="es" @if($zsEn) hidden @endif>Volver al inicio</span><span lang="en" @unless($zsEn) hidden @endunless>Go home</span></a>
        </div>
      </section>
      <div class="z-figure" aria-hidden="true">
        <i class="z-ring"></i><i class="z-ring two"></i><i class="z-ring three"></i>
        <i class="z-spark"></i><i class="z-spark s2"></i><i class="z-spark s3"></i><i class="z-spark s4"></i>
        <i class="z-globe"></i><i class="z-globe small"></i>
        <i class="z-asset c3"></i>
      </div>
@endsection
