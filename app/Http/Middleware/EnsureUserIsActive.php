<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Cierra la sesión de usuarios desactivados aunque tengan una sesión abierta. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->activo) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Su cuenta está desactivada.'], 401);
            }

            return redirect()->route('login')->withErrors(['email' => 'Su cuenta está desactivada. Comuníquese con el administrador.']);
        }

        return $next($request);
    }
}
