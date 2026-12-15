<?php

namespace Ahinest\LogViewer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Evita redirecciones de autenticación y validación al limpiar desde la API.
 */
class ExpectJsonForApiClear
{
    /**
     * Solicita errores JSON antes de ejecutar los middleware configurados.
     */
    public function handle(Request $request, Closure $next)
    {
        if (config('logviewer.ui') === 'api') {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
