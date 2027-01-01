{{-- Documento autónomo. Las vistas de error pueden servirse sin Vite, base de datos ni sesión. --}}
@php
    $locale = app()->getLocale() === 'en' ? 'en' : 'es';
    $variant = trim($__env->yieldContent('zs-variant'));
    $art = trim($__env->yieldContent('zs-art'));
    $code = $status ?? $variant;
    $heading = fn (string $language) => __('nova-errors.pages.'.$variant.'.0', [], $language);
    $title = fn (string $language) => $code.' · '.$heading($language).' · ZanevSpace';
    $label = fn (string $key, ?string $language = null) => __('nova-errors.'.$key, [], $language ?? $locale);
    $links = ['/#funciones'=>'features', '/#como'=>'steps', '/#preguntas'=>'faq'];
    // Los destinos son GET predeterminados. El retorno de idioma lleva una lista propia de rutas.
    $primary = match ($variant) {
        '419' => match (request()->path()) {
            'locale' => [\App\Http\Controllers\LocaleController::expiredReturn(request()), 'back_page', 'arrow-right'],
            'register' => ['/register', 'back_register', 'arrow-right'],
            'forgot-password' => ['/forgot-password', 'back_forgot', 'arrow-right'],
            'reset-password' => ['/reset-password', 'back_reset', 'arrow-right'],
            'verify-email', 'verify-email/resend' => ['/verify-email', 'back_verify', 'arrow-right'],
            default => ['/login', 'login', 'arrow-right'],
        },
        '401' => ['/login', 'login', 'arrow-right'],
        default => ['/', 'start', 'house'],
    };
    $secondary = match ($variant) {
        '401', '419' => ['/', 'home', null],
        '429' => ['/login', 'login', 'log-in'],
        default => ['/dashboard', 'dashboard', 'arrow-up-right'],
    };
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title data-title-es="{{ $title('es') }}" data-title-en="{{ $title('en') }}">{{ $title($locale) }}</title>
    <link rel="icon" href="/zs-errors/header.png">
    <link rel="stylesheet" href="/zs-errors/errors.css">
    <link rel="stylesheet" href="/zs-errors/nova.css">
    <script defer src="/zs-errors/language.js"></script>
</head>
<body>
<div class="pub-shell pub-error" data-error-variant="{{ $variant }}">
    <a class="pub-skip" href="#contenido">@include('errors.text', ['key'=>'skip'])</a>
    <header class="pub-nav pub-limit">
        <div class="pub-brand">
            <a class="brand" href="/"><img src="/zs-errors/header.png" width="39" height="39" alt=""><span class="brand-name">Zanev<em>Space</em>@if(config('branding.beta_badge', true))<b class="brand-beta">BETA</b>@endif</span></a>
        </div>
        <nav class="pub-mainnav" aria-label="{{ $label('main') }}" data-label-es="{{ $label('main', 'es') }}" data-label-en="{{ $label('main', 'en') }}">
            @foreach ($links as $href => $key)
                <a href="{{ $href }}">@include('errors.text', ['key'=>$key])</a>
            @endforeach
        </nav>
        <div class="pub-actions">
            <div class="pub-lang" role="group" aria-label="{{ $label('language') }}" data-label-es="Idioma" data-label-en="Language" data-zs-switch hidden>
                @foreach (['es'=>'Español','en'=>'English'] as $language => $name)
                    <button type="button" aria-label="{{ $name }}" aria-pressed="{{ $locale === $language ? 'true' : 'false' }}" data-zs-lang="{{ $language }}">{{ strtoupper($language) }}</button>
                @endforeach
            </div>
            <div class="pub-entry"><a class="btn primary" href="/login">@include('errors.text', ['key'=>'login'])</a></div>
            <details class="pub-menu">
                <summary aria-label="{{ $label('menu') }}" data-label-es="{{ $label('menu', 'es') }}" data-label-en="{{ $label('menu', 'en') }}"><x-ui-icon name="menu" :size="22" /></summary>
                <nav aria-label="{{ $label('mobile') }}" data-label-es="{{ $label('mobile', 'es') }}" data-label-en="{{ $label('mobile', 'en') }}">
                    @foreach ($links + ['/login'=>'login','/register'=>'register'] as $href => $key)
                        <a href="{{ $href }}">@include('errors.text', ['key'=>$key])</a>
                    @endforeach
                    @foreach (['es', 'en'] as $language)
                        <a href="/demo/{{ $language }}" data-zs-only="{{ $language }}" @if($locale !== $language) hidden @endif>{{ $label('demo', $language) }}</a>
                    @endforeach
                </nav>
            </details>
        </div>
    </header>
    <main id="contenido" tabindex="-1">
        <div class="pub-fault pub-limit">
            <section aria-labelledby="zs-title">
                <div class="pub-eyebrow"><span class="pub-dash"></span>Error {{ $code }}</div>
                <h1 id="zs-title">@include('errors.text', ['key'=>'pages.'.$variant.'.0'])</h1>
                <p>@include('errors.text', ['key'=>$variant === '419' && $primary[0] !== '/login' ? 'fresh' : 'pages.'.$variant.'.1'])</p>
                <div class="pub-buttons">
                    @foreach ([$primary, $secondary] as [$href, $key, $icon])
                        <a @class(['btn', 'primary'=>$loop->first, 'ghost'=>$loop->last]) href="{{ $href }}">@include('errors.text', ['key'=>$key])@if($icon)<x-ui-icon :name="$icon" :size="17" />@endif</a>
                    @endforeach
                </div>
            </section>
            <div class="pub-art" aria-hidden="true">
                <svg class="pub-stars" viewBox="0 0 640 580" fill="#c6fff1">
                    @for ($n = 0; $n < 150; $n++)
                        <circle cx="{{ ($n * $n * 17 + 515 * $n + 49) % 637 }}" cy="{{ ($n * $n * 29 + $n * 201 + 63) % 579 }}"
                            r="{{ [.5, .75, 1, 1.3][$n % 4] }}" opacity="{{ [.25, .45, .65][$n % 3] }}" />
                    @endfor
                    <g fill="#e1fff7">
                        @foreach ([[98,237], [343,37], [530,407], [311,512], [580,143], [62,358]] as [$x,$y])
                            <path transform="translate({{ $x }} {{ $y }})" d="M0 -7Q.45 -1 5 0Q.45 .5 0 7Q-.45 .5 -5 0Q-.45 -.5 0 -7Z"/>
                        @endforeach
                    </g>
                </svg>
                <b>{{ $variant }}</b><div class="pub-{{ $art }}"></div>
            </div>
        </div>
    </main>
    <footer class="pub-footer pub-limit">
        <span>ZanevSpace {{ now()->year }}</span>
        <nav aria-label="{{ $label('footer') }}" data-label-es="{{ $label('footer', 'es') }}" data-label-en="{{ $label('footer', 'en') }}">
            <a href="/trademarks">@include('errors.text', ['key'=>'trademarks'])</a>
            <a href="/catalog/credits">@include('errors.text', ['key'=>'credits'])</a>
        </nav>
    </footer>
</div>
</body>
</html>
