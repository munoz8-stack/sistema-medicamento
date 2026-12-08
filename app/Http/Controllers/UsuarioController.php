<?php

namespace App\Http\Controllers;

use App\Http\Requests\UsuarioRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;

class UsuarioController extends Controller
{
    public function __construct(private AuditoriaService $auditoria) {}

    public function index(Request $request)
    {
        $usuarios = User::with('role')
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$t}%")->orWhere('email', 'ilike', "%{$t}%")))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('usuarios.index', ['usuarios' => $usuarios, 'roles' => Role::with('permissions')->get()]);
    }

    public function create()
    {
        return view('usuarios.form', ['usuario' => new User(['activo' => true]), 'roles' => Role::all()]);
    }

    public function store(UsuarioRequest $request)
    {
        $usuario = User::create($request->safe()->only(['name', 'email', 'dni', 'role_id', 'password']) + ['activo' => true]);
        $this->auditoria->registrar('usuario.creado', $usuario, $usuario->email, null, $usuario->toArray());

        return redirect()->route('usuarios.index')->with('ok', 'Usuario creado.');
    }

    public function edit(User $usuario)
    {
        return view('usuarios.form', ['usuario' => $usuario, 'roles' => Role::all()]);
    }

    public function update(UsuarioRequest $request, User $usuario)
    {
        $datos = $request->safe()->only(['name', 'email', 'dni', 'role_id']);
        if ($request->filled('password')) {
            $datos['password'] = $request->password;
        }
        if ($usuario->id === $request->user()->id && (int) $datos['role_id'] !== $usuario->role_id) {
            return back()->withErrors(['role_id' => 'No puede cambiar su propio rol.']);
        }
        $antes = $usuario->toArray();
        $usuario->update($datos);
        $this->auditoria->registrar('usuario.editado', $usuario, $usuario->email, $antes, $usuario->fresh()->toArray());

        return redirect()->route('usuarios.index')->with('ok', 'Usuario actualizado.');
    }

    public function alternarEstado(Request $request, User $usuario)
    {
        if ($usuario->id === $request->user()->id) {
            return back()->with('error', 'No puede desactivar su propia cuenta.');
        }
        $usuario->update(['activo' => ! $usuario->activo]);
        $this->auditoria->registrar($usuario->activo ? 'usuario.activado' : 'usuario.desactivado', $usuario, $usuario->email);

        return back()->with('ok', $usuario->activo ? 'Cuenta activada.' : 'Cuenta desactivada.');
    }
}
