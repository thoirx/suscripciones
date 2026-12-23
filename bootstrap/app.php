<?php

use App\Http\Middleware\RequireTrustedHost;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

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
        $exceptions->dontFlash(['token', 'cf-turnstile-response', 'telegram_code']);
    })->create();

if ($basePath === '/home/www/private/zanevspace') {
    $app->usePublicPath('/home/www/public');
}

return $app;
