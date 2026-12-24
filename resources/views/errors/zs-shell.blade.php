@php
    $zsEn = str_starts_with(strtolower((string) app()->getLocale()), 'en');
@endphp
<!doctype html>
<html lang="{{ $zsEn ? 'en' : 'es' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="dark">
  <meta name="robots" content="noindex,nofollow">
  <meta name="referrer" content="no-referrer">
  <title data-title-es="@yield('zs-title-es')" data-title-en="@yield('zs-title-en')">@if($zsEn)@yield('zs-title-en')@else @yield('zs-title-es')@endif</title>
  <link rel="icon" href="/zs-errors/header.png">
  <link rel="stylesheet" href="/zs-errors/errors.css">

  <script defer src="/zs-errors/language.js"></script>

</head>
<body>
<div class="z-page">
  <header class="z-wrap z-head">
    <a href="/" class="z-brand"><img src="/zs-errors/header.png" width="40" height="40" alt=""><span>Zanev<em>Space</em>@if(config('branding.beta_badge', true))<b>BETA</b>@endif</span></a>
    <div class="z-switch" role="group" aria-label="Idioma" data-label-es="Idioma" data-label-en="Language" data-zs-switch hidden>
        <button type="button" aria-label="Español" data-zs-lang="es" aria-pressed="true">ES</button>
        <button type="button" aria-label="English" data-zs-lang="en" aria-pressed="false">EN</button>
      </div>
  </header>
  <main class="z-wrap z-body" id="main">
      @yield('zs-content')
  </main>
  <footer class="z-wrap">
    <div class="z-foot">
      <span>© 2026 ZanevSpace</span>
      <a class="z-links" href="/#preguntas"><span lang="es" @if($zsEn) hidden @endif>Preguntas frecuentes</span><span lang="en" @unless($zsEn) hidden @endunless>Frequently asked questions</span><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7 7h10v10"/><path d="M7 17 17 7"/></svg></a>
    </div>
  </footer>
</div>
</body>
</html>
