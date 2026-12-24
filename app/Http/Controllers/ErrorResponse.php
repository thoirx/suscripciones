<?php

namespace App\Http\Controllers;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ErrorResponse
{
    private const STATUSES = [400, 401, 403, 404, 405, 419, 422, 429, 500, 502, 503, 504];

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
        return self::forStatus($request, $status, $error instanceof HttpExceptionInterface ? $error->getHeaders() : [], $error);
    }

    public static function forStatus(Request $request, int $status, array $headers = [], ?Throwable $exception = null): Response
    {
        $reference = $status >= 500 ? self::reference($request) : null;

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
            $response = response()->view('errors.'.$view, ['exception' => $exception], $status, $headers);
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
