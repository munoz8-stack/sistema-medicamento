<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesPermisosSeeder extends Seeder
{
    public const PERMISOS = [
        // slug => [nombre, grupo]
        'medicamentos.ver' => ['Consultar catálogo de medicamentos', 'Catálogo'],
        'medicamentos.gestionar' => ['Registrar, editar y desactivar medicamentos', 'Catálogo'],
        'lotes.ver' => ['Consultar lotes y vencimientos', 'Lotes'],
        'lotes.crear' => ['Registrar lotes encontrados durante el conteo', 'Lotes'],
        'lotes.gestionar' => ['Editar lotes y registrar movimientos de stock', 'Lotes'],
        'inventarios.realizar' => ['Realizar inventarios (escanear y registrar cajas)', 'Inventarios'],
        'inventarios.ver_todos' => ['Consultar todos los inventarios', 'Inventarios'],
        'inventarios.revisar' => ['Aprobar u observar inventarios', 'Inventarios'],
        'inventarios.anular' => ['Anular inventarios', 'Inventarios'],
        'ajustes.autorizar' => ['Autorizar ajustes de stock por diferencias', 'Inventarios'],
        'reportes.generar' => ['Generar reportes PDF y Excel', 'Reportes'],
        'usuarios.gestionar' => ['Administrar usuarios', 'Administración'],
        'configuracion.gestionar' => ['Configurar el sistema y copias de seguridad', 'Administración'],
        'auditoria.ver' => ['Consultar el registro de auditoría', 'Administración'],
    ];

    public const ROLES = [
        Role::ADMINISTRADOR => ['Administrador', 'Acceso completo al sistema', '*'],
        Role::SUPERVISOR => ['Supervisor', 'Revisa, aprueba u observa inventarios y genera reportes', [
            'medicamentos.ver', 'lotes.ver', 'inventarios.ver_todos', 'inventarios.revisar', 'reportes.generar', 'auditoria.ver',
        ]],
        Role::PERSONAL => ['Personal de farmacia', 'Realiza inventarios: escanea cajas y registra cajas abiertas', [
            'medicamentos.ver', 'lotes.ver', 'lotes.crear', 'inventarios.realizar',
        ]],
    ];

    public function run(): void
    {
        foreach (self::PERMISOS as $slug => [$nombre, $grupo]) {
            Permission::updateOrCreate(['slug' => $slug], ['nombre' => $nombre, 'grupo' => $grupo]);
        }

        foreach (self::ROLES as $slug => [$nombre, $descripcion, $permisos]) {
            $rol = Role::updateOrCreate(['slug' => $slug], ['nombre' => $nombre, 'descripcion' => $descripcion]);
            $ids = $permisos === '*' ? Permission::pluck('id') : Permission::whereIn('slug', $permisos)->pluck('id');
            $rol->permissions()->sync($ids);
        }
    }
}
