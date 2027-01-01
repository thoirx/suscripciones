<?php

/* Nota de aprendizaje.
 * Resuelve el idioma entre las opciones de la aplicación para el middleware
 * web y las respuestas que se producen antes de que este se ejecute.
 */

namespace App\Http\Middleware;

use App\Services\GlobalSettings;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::preference($request);
        if ($locale === null) {
            try {
                $locale = GlobalSettings::defaultLocale();
            } catch (QueryException) {
                // La portada y los formularios públicos siguen disponibles al instalar o durante una caída de la base.
                $locale = config('app.default_locale');
            }
        }
        app()->setLocale($locale);

        return $next($request);
    }

    /** Recupera la preferencia del usuario o la sesión, con el respaldo que corresponda a la respuesta. */
    public static function resolve(Request $request, ?string $fallback = null): string
    {
        // Las respuestas tempranas pueden producirse sin una base disponible.
        return self::preference($request) ?? $fallback ?? config('app.default_locale');
    }

    private static function preference(Request $request): ?string
    {
        $locale = $request->user()?->locale ?? ($request->hasSession() ? $request->session()->get('locale') : null);

        return in_array($locale, config('app.supported_locales'), true) ? $locale : null;
    }
}
