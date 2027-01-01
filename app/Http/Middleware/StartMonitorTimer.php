<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mide con reloj monotónico. La marca vive solo en la memoria de esta petición. */
final class StartMonitorTimer
{
    public const ATTRIBUTE = 'monitor_started_ns';

    public function handle(Request $request, Closure $next): Response
    {
        if (config('monitor.enabled') && $request->isMethod('GET')) {
            $request->attributes->set(self::ATTRIBUTE, hrtime(true));
        }

        return $next($request);
    }
}
