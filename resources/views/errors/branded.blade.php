<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('code') · ZanevSpace</title>
    <x-brand-icons />
    <style>
        body{margin:0;background:#0D1420;color:#E7EDF5;font:1rem/1.5 'Segoe UI',Arial,sans-serif}
        main{max-width:36rem;margin:10vh auto;padding:1.5rem;background:#151E2C;border:1px solid #293547}
        a{color:#5CE2B0}.brand{display:flex;align-items:center;gap:.65rem;color:#E7EDF5;text-decoration:none}
        :focus-visible{outline:2px solid #5CE2B0;outline-offset:3px}
    </style>
</head>
<body>
    <main>
        <x-brand-logo />
        <h1>@yield('code')</h1>
        <p>{{ __('brand.'.trim($__env->yieldContent('description', 'unavailable'))) }}</p>
        <a href="{{ route('home') }}">{{ __('brand.home') }}</a>
    </main>
</body>
</html>
