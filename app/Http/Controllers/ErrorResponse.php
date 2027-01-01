<?php

/* Nota de aprendizaje.
 * Adapta los errores HTTP a HTML, JSON o texto. La respuesta 419 recupera
 * el idioma sin retener los datos del formulario que se rechazó.
 */

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ErrorResponse
{
    private const STATUSES = [400, 401, 403, 404, 405, 408, 410, 413, 419, 422, 429, 500, 502, 503, 504];

    public static function render(Throwable $error, Request $request): ?Response
    {
        if ($error instanceof AuthenticationException || $error instanceof HttpResponseException || $error instanceof ValidationException) {
            return null;
        }
        if (! $error instanceof HttpExceptionInterface && config('app.debug')) {
            return null;
        }

        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        if ($status < 400 || $status >= 600) {
            return null;
        }
        return self::forStatus($request, $status, $error instanceof HttpExceptionInterface ? $error->getHeaders() : []);
    }

    public static function forStatus(Request $request, int $status, array $headers = []): Response
    {
        $reference = $status >= 500 ? self::reference($request) : null;

        if ($status === 419) {
            // CSRF puede rechazar antes de SetLocale. Al vencer la sesión, el navegador aporta su idioma.
            $locale = SetLocale::resolve($request, $request->getPreferredLanguage(config('app.supported_locales')));
            app()->setLocale($locale);
            if (! $request->expectsJson() && $request->hasSession() && ! $request->session()->has('locale')) {
                // El siguiente GET conserva esta preferencia, sin guardar los campos rechazados.
                $request->session()->put('locale', $locale);
            }
            $headers['Cache-Control'] = 'private, no-store';
            $headers['Content-Language'] = $locale;
        } elseif (! $request->hasSession()) {
            // Una ruta inexistente puede fallar antes del middleware web. El idioma no necesita una cuenta.
            app()->setLocale($request->getPreferredLanguage(config('app.supported_locales')) ?? config('app.default_locale'));
        }

        if ($request->expectsJson()) {
            $title = 'brand.title_'.$status;
            $payload = ['message' => __(\Illuminate\Support\Facades\Lang::has($title)
                ? $title : ($status >= 500 ? 'brand.title_500' : 'feedback.review'))];
            if ($reference !== null) {
                $payload['reference'] = $reference;
            }
            $response = response()->json($payload, $status, $headers);
        } elseif (self::isResource($request) || $request->routeIs('telegram.webhook')) {
            $response = response('', $status, $headers)->header('Content-Type', 'text/plain; charset=UTF-8');
        } else {
            $view = in_array($status, self::STATUSES, true) ? (string) $status : ($status >= 500 ? '5xx' : '4xx');
            // Las vistas reciben solo el estado. Los detalles de la excepción quedan fuera del documento.
            $response = response()->view('errors.'.$view, ['status' => $status], $status, $headers);
            if ($status === 500) {
                $response->header('X-Error-Reference', $reference);
            }
        }

        return $response->header('Referrer-Policy', 'no-referrer')->header('X-Content-Type-Options', 'nosniff');
    }

    public static function reference(Request $request): string
    {
        $reference = $request->attributes->get('error_reference');
        if (! is_string($reference)) {
            $reference = bin2hex(random_bytes(6));
            $request->attributes->set('error_reference', $reference);
        }

        return $reference;
    }

    private static function isResource(Request $request): bool
    {
        return $request->routeIs('catalog.logo', 'admin.services.logos.preview')
            || $request->is('catalog/images/*', 'build/*', 'storage/*', 'images/*', 'zs-errors/*', 'favicon.ico')
            || preg_match('/\.(?:png|webp|jpe?g|gif|svg|ico|css|js|woff2?)\z/i', $request->path())
            || in_array($request->header('Sec-Fetch-Dest'), ['image', 'style', 'script', 'font', 'manifest', 'video', 'audio'], true);
    }
}
