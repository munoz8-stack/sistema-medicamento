<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Carga solo datos estructurales (roles, permisos y un administrador inicial).
 * No se cargan medicamentos de ejemplo: el catálogo se registra con los productos reales de la farmacia.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesPermisosSeeder::class);

        $email = env('ADMIN_EMAIL', 'admin@farmacia.local');
        if (! User::where('email', $email)->exists()) {
            User::create([
                'name' => env('ADMIN_NAME', 'Administrador'),
                'email' => $email,
                'password' => env('ADMIN_PASSWORD') ?: 'CambiarClave2026!',
                'role_id' => Role::where('slug', Role::ADMINISTRADOR)->value('id'),
                'activo' => true,
            ]);
            $this->command?->warn("Administrador inicial: {$email} — cambie la contraseña al ingresar.");
        }
    }
}
