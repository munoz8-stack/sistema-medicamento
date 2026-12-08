<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request, AuditoriaService $auditoria)
    {
        $credenciales = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Bloqueo temporal tras 5 intentos fallidos por correo + IP
        $clave = Str::lower($request->input('email')).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Demasiados intentos. Intente nuevamente en '.RateLimiter::availableIn($clave).' segundos.',
            ]);
        }

        if (! Auth::attempt($credenciales + ['activo' => true], $request->boolean('remember'))) {
            RateLimiter::hit($clave, 60);
            $auditoria->registrar('auth.login_fallido', null, 'Intento fallido para '.Str::limit($request->input('email'), 100));
            throw ValidationException::withMessages(['email' => 'Credenciales incorrectas o cuenta desactivada.']);
        }

        RateLimiter::clear($clave);
        $request->session()->regenerate();
        $request->user()->forceFill(['ultimo_acceso' => now()])->save();
        $auditoria->registrar('auth.login', $request->user(), 'Inicio de sesión');

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, AuditoriaService $auditoria)
    {
        $auditoria->registrar('auth.logout', $request->user(), 'Cierre de sesión');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('ok', 'Sesión cerrada correctamente.');
    }
}
