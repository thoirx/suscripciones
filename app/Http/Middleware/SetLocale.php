<?php

/* Nota de aprendizaje.
 * Resuelve el idioma entre las opciones de la aplicación para el middleware
 * web y las respuestas que se producen antes de que este se ejecute.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::resolve($request));

        return $next($request);
    }

    /** Recupera la preferencia del usuario o la sesión, con el respaldo que corresponda a la respuesta. */
    public static function resolve(Request $request, ?string $fallback = null): string
    {
        $locale = $request->user()?->locale ?? ($request->hasSession() ? $request->session()->get('locale') : null);

        return in_array($locale, config('app.supported_locales'), true) ? $locale : ($fallback ?? config('app.default_locale'));
    }
}
