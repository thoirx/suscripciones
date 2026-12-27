<?php

/* Nota de aprendizaje. Exige que el formulario pertenezca a la sesión que lo recibe. */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\TokenMismatchException;

final class RequireFreshForm extends PreventRequestForgery
{
    /** Comprueba vigencia antes de las cuotas y acciones de las rutas que lo requieran. */
    public function handle($request, Closure $next)
    {
        // Laravel ya comprueba CSRF. Aquí su comparador vincula el envío con la sesión vigente.
        if (! $this->runningUnitTests() && ! $this->tokensMatch($request)) {
            throw new TokenMismatchException;
        }

        return $next($request);
    }
}
