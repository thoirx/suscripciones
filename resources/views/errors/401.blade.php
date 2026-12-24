@extends('errors.zs-shell')
@php
    $zsEn = str_starts_with(strtolower((string) app()->getLocale()), 'en');
@endphp
@section('zs-title-es')401 · Inicia sesión para continuar. · ZanevSpace @endsection
@section('zs-title-en')401 · Sign in to continue. · ZanevSpace @endsection
@section('zs-content')
      <section class="z-copy" aria-labelledby="zs-title">
        <div class="z-kicker"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/></svg><span>Error 401</span></div>
        <h1 id="zs-title" class="long"><span lang="es" @if($zsEn) hidden @endif>Inicia sesión<br> <em class="z-gradient">para continuar.</em></span><span lang="en" @unless($zsEn) hidden @endunless>Sign in<br> <em class="z-gradient">to continue.</em></span></h1>
        <p><span lang="es" @if($zsEn) hidden @endif>Necesitas iniciar sesión para acceder a esta página. Utiliza el correo y la contraseña de tu cuenta.</span><span lang="en" @unless($zsEn) hidden @endunless>You need to sign in to access this page. Use the email address and password for your account.</span></p>
        <div class="z-action">
          <a class="z-btn z-main" href="/login"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" x2="3" y1="12" y2="12"/></svg><span lang="es" @if($zsEn) hidden @endif>Iniciar sesión</span><span lang="en" @unless($zsEn) hidden @endunless>Sign in</span></a>
          <a class="z-btn" href="/"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg><span lang="es" @if($zsEn) hidden @endif>Volver al inicio</span><span lang="en" @unless($zsEn) hidden @endunless>Go home</span></a>
        </div>
      </section>
      <div class="z-figure" aria-hidden="true">
        <i class="z-ring"></i><i class="z-ring two"></i><i class="z-ring three"></i>
        <i class="z-spark"></i><i class="z-spark s2"></i><i class="z-spark s3"></i><i class="z-spark s4"></i>
        <i class="z-globe"></i><i class="z-globe small"></i>
        <i class="z-asset b2"></i>
      </div>
@endsection
