<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as ReglaPassword;

class PasswordController extends Controller
{
    public function solicitar()
    {
        return view('auth.olvide');
    }

    public function enviarEnlace(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Mismo mensaje exista o no el correo (no revela qué cuentas existen).
        return back()->with('ok', 'Si el correo está registrado, recibirá un enlace para restablecer la contraseña.');
    }

    public function formulario(Request $request, string $token)
    {
        return view('auth.restablecer', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function restablecer(Request $request, AuditoriaService $auditoria)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', ReglaPassword::min(8)->letters()->numbers()],
        ]);

        $estado = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) use ($auditoria) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
            $auditoria->registrar('auth.password_restablecido', $user, 'Contraseña restablecida por enlace', null, null, $user->id);
        });

        return $estado === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('ok', 'Contraseña actualizada. Ya puede iniciar sesión.')
            : back()->withErrors(['email' => 'El enlace no es válido o ya expiró.']);
    }

    /** Cambio de contraseña del usuario autenticado. */
    public function cambiar(Request $request, AuditoriaService $auditoria)
    {
        $request->validate([
            'actual' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', ReglaPassword::min(8)->letters()->numbers()],
        ], ['actual.current_password' => 'La contraseña actual no es correcta.']);

        $request->user()->update(['password' => $request->password]);
        $auditoria->registrar('auth.password_cambiado', $request->user(), 'Cambio de contraseña');

        return back()->with('ok', 'Contraseña actualizada.');
    }
}
