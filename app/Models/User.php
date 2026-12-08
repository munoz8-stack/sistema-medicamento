<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'dni', 'role_id', 'activo', 'password', 'ultimo_acceso'];

    protected $hidden = ['password', 'remember_token'];

    /** Caché por petición de los slugs de permisos del usuario. */
    private ?array $permisosCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acceso' => 'datetime',
            'activo' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function inventarios(): HasMany
    {
        return $this->hasMany(Inventario::class, 'responsable_id');
    }

    public function permisos(): array
    {
        if ($this->permisosCache === null) {
            $this->permisosCache = $this->role
                ? $this->role->permissions()->pluck('slug')->all()
                : [];
        }

        return $this->permisosCache;
    }

    public function tienePermiso(string $slug): bool
    {
        return $this->activo && in_array($slug, $this->permisos(), true);
    }

    public function esRol(string $slug): bool
    {
        return $this->role?->slug === $slug;
    }

    public function esAdministrador(): bool
    {
        return $this->esRol(Role::ADMINISTRADOR);
    }
}
