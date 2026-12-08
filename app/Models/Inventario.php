<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventario extends Model
{
    public const EN_PROCESO = 'en_proceso';
    public const PENDIENTE = 'pendiente_revision';
    public const APROBADO = 'aprobado';
    public const OBSERVADO = 'observado';
    public const ANULADO = 'anulado';

    public const ESTADOS = [
        self::EN_PROCESO => 'En proceso',
        self::PENDIENTE => 'Pendiente de revisión',
        self::APROBADO => 'Aprobado',
        self::OBSERVADO => 'Observado',
        self::ANULADO => 'Anulado',
    ];

    protected $fillable = [
        'codigo', 'alcance', 'fecha_inicio', 'fecha_fin', 'responsable_id', 'estado', 'observaciones',
        'revisado_por', 'fecha_revision', 'observacion_revision',
    ];

    protected $casts = [
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
        'fecha_revision' => 'datetime',
    ];

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por');
    }

    public function medicamentos(): BelongsToMany
    {
        return $this->belongsToMany(Medicamento::class, 'inventario_medicamento');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(InventarioDetalle::class);
    }

    public function escaneos(): HasMany
    {
        return $this->hasMany(Escaneo::class);
    }

    public function ajustes(): HasMany
    {
        return $this->hasMany(AjusteStock::class);
    }

    public function esEditable(): bool
    {
        return $this->estado === self::EN_PROCESO;
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }
}
