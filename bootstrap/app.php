<?php

use App\Http\Middleware\RequireTrustedHost;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;

$basePath = dirname(__DIR__);
$app = Application::configure(basePath: $basePath)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequireTrustedHost::class);
        $middleware->web(append: [SetLocale::class]);
        $middleware->validateCsrfTokens(except: ['integrations/telegram']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['token', 'account_code', 'cf-turnstile-response', 'telegram_code']);
        $exceptions->report(function (Throwable $error): ?bool {
            if (! app()->bound('request') || ! request()->routeIs('password.*', 'verification.*')) {
                return null;
            }

            Log::error('Account recovery or verification failed.', ['type' => $error::class]);

            return false;
        });
    })->create();

if ($basePath === '/home/www/private/zanevspace') {
    $app->usePublicPath('/home/www/public');
}

return $app;
