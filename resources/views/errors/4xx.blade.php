@extends('errors.zs-shell')
@php
    $zsEn = str_starts_with(strtolower((string) app()->getLocale()), 'en');
@endphp
@php
    $zsStatus = isset($exception) && $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
        ? (int) $exception->getStatusCode() : 0;
    $zsStatus = $zsStatus >= 400 && $zsStatus < 500 ? $zsStatus : '4xx';
@endphp
@section('zs-title-es'){{ $zsStatus }} · No se pudo continuar. · ZanevSpace @endsection
@section('zs-title-en'){{ $zsStatus }} · Unable to continue. · ZanevSpace @endsection
@section('zs-content')
      <section class="z-copy" aria-labelledby="zs-title">
        <div class="z-kicker"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg><span>Error {{ $zsStatus }}</span></div>
        <h1 id="zs-title"><span lang="es" @if($zsEn) hidden @endif>No se pudo<br> <em class="z-gradient">continuar.</em></span><span lang="en" @unless($zsEn) hidden @endunless>Unable to<br> <em class="z-gradient">continue.</em></span></h1>
        <p><span lang="es" @if($zsEn) hidden @endif>No hemos podido completar la solicitud. Abre la página desde el inicio y vuelve a intentarlo.</span><span lang="en" @unless($zsEn) hidden @endunless>We couldn’t complete the request. Open the page from the home page and try again.</span></p>
        <div class="z-action">
          <a class="z-btn z-main" href="/"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg><span lang="es" @if($zsEn) hidden @endif>Volver al inicio</span><span lang="en" @unless($zsEn) hidden @endunless>Go home</span></a>
          <a class="z-btn" href="/dashboard"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg><span lang="es" @if($zsEn) hidden @endif>Ir a mi panel</span><span lang="en" @unless($zsEn) hidden @endunless>My dashboard</span></a>
        </div>
      </section>
      <div class="z-figure" aria-hidden="true">
        <i class="z-ring"></i><i class="z-ring two"></i><i class="z-ring three"></i>
        <i class="z-spark"></i><i class="z-spark s2"></i><i class="z-spark s3"></i><i class="z-spark s4"></i>
        <i class="z-globe"></i><i class="z-globe small"></i>
        <i class="z-asset b1"></i>
      </div>
@endsection
