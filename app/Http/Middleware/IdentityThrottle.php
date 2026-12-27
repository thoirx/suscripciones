<?php

/* Nota de aprendizaje. Aplica la dimensión IP antes de entrar al controlador de identidad. */

namespace App\Http\Middleware;

use App\Services\IdentityLimits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cuenta cada solicitud antes de que la validación consulte una cuenta o compruebe un código. */
final class IdentityThrottle
{
    public function __construct(private IdentityLimits $limits) {}

    public function handle(Request $request, Closure $next, string $operation): Response
    {
        // Laravel ya aplica su lista de proxies confiables. Aquí no se leen cabeceras reenviadas.
        $origin = $request->ip();
        $this->limits->ip($operation, $origin);

        return $next($request);
    }
}
