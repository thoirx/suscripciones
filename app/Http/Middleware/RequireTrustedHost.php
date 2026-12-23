<?php

namespace App\Http\Middleware;

use App\Support\AccountOrigin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTrustedHost
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array($request->getHost(), AccountOrigin::hosts(), true), 421);

        return $next($request);
    }
}
