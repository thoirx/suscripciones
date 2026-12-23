<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale ?? $request->session()->get('locale');
        $default = config('app.default_locale');

        app()->setLocale(in_array($locale, config('app.supported_locales'), true) ? $locale : $default);

        return $next($request);
    }
}
