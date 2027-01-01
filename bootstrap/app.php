<?php

/* Nota de aprendizaje. Configura middleware y excepciones. También protege campos sensibles de clientes antiguos. */

use App\Http\Controllers\ErrorResponse;
use App\Http\Controllers\FormFeedback;
use App\Http\Middleware\ReadCatalogPreviewSession;
use App\Http\Middleware\RequireTrustedHost;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\StartMonitorTimer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;

$basePath = dirname(__DIR__);
$app = Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequireTrustedHost::class);
        $middleware->append(StartMonitorTimer::class);
        $middleware->web(append: [SetLocale::class]);
        // La ruta privada de PNG abre su sesión sin escritura antes de comprobar la cuenta.
        $middleware->prependToPriorityList(StartSession::class, ReadCatalogPreviewSession::class);
        $middleware->validateCsrfTokens(except: ['integrations/telegram']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // El campo del widget retirado sigue excluido para clientes con una página antigua.
        $exceptions->dontFlash(['_token', 'token', 'account_code', 'cf-turnstile-response', 'telegram_code', 'signature']);
        $exceptions->render(static fn (ValidationException $error, Request $request) => FormFeedback::validation($error, $request));
        $exceptions->render(static fn (Throwable $error, Request $request) => ErrorResponse::render($error, $request));
        $exceptions->report(function (Throwable $error): ?bool {
            if (! app()->bound('request') || (app()->runningInConsole() && request()->route() === null)
                || (config('app.debug') && ! FormFeedback::identity(request()))) {
                return null;
            }

            Log::error('HTTP request failed.', ['type' => $error::class, 'reference' => ErrorResponse::reference(request())]);

            return false;
        });
    })->create();

if ($basePath === '/home/www/private/zanevspace') {
    $app->usePublicPath('/home/www/public');
}

return $app;
