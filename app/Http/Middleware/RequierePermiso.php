<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso en rutas: ->middleware('permiso:medicamentos.gestionar')  (varios separados por "|": basta uno)
 */
class RequierePermiso
{
    public function handle(Request $request, Closure $next, string $permisos): Response
    {
        $user = $request->user();
        foreach (explode('|', $permisos) as $permiso) {
            if ($user && $user->tienePermiso($permiso)) {
                return $next($request);
            }
        }

        abort(403, 'No tiene permiso para realizar esta acción.');
    }
}
