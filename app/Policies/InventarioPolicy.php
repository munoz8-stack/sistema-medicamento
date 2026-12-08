<?php

namespace App\Policies;

use App\Models\Escaneo;
use App\Models\Inventario;
use App\Models\User;

class InventarioPolicy
{
    /** Ver: quien puede ver todos, el responsable o quien participó en el conteo. */
    public function view(User $user, Inventario $inv): bool
    {
        return $user->tienePermiso('inventarios.ver_todos')
            || $inv->responsable_id === $user->id
            || ($inv->estado === Inventario::EN_PROCESO && $user->tienePermiso('inventarios.realizar'))
            || Escaneo::where('inventario_id', $inv->id)->where('user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->tienePermiso('inventarios.realizar');
    }

    /** Escanear / registrar cajas: cualquier miembro del personal autorizado mientras esté en proceso. */
    public function operar(User $user, Inventario $inv): bool
    {
        return $inv->estado === Inventario::EN_PROCESO && $user->tienePermiso('inventarios.realizar');
    }

    public function finalizar(User $user, Inventario $inv): bool
    {
        return $inv->estado === Inventario::EN_PROCESO
            && $user->tienePermiso('inventarios.realizar')
            && ($inv->responsable_id === $user->id || $user->esAdministrador());
    }

    /**
     * Aprobar / observar: requiere permiso de revisión. Segregación de funciones: quien hizo el
     * conteo no puede aprobarlo, salvo el administrador.
     */
    public function revisar(User $user, Inventario $inv): bool
    {
        return $inv->estado === Inventario::PENDIENTE
            && $user->tienePermiso('inventarios.revisar')
            && ($inv->responsable_id !== $user->id || $user->esAdministrador());
    }

    public function reabrir(User $user, Inventario $inv): bool
    {
        return $inv->estado === Inventario::OBSERVADO
            && $user->tienePermiso('inventarios.realizar')
            && ($inv->responsable_id === $user->id || $user->esAdministrador());
    }

    public function anular(User $user, Inventario $inv): bool
    {
        return in_array($inv->estado, [Inventario::EN_PROCESO, Inventario::PENDIENTE, Inventario::OBSERVADO], true)
            && $user->tienePermiso('inventarios.anular');
    }
}
