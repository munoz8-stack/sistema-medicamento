<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Medicamento extends Model
{
    protected $fillable = [
        'dci', 'nombre_comercial', 'concentracion', 'forma_farmaceutica', 'unidad_medida',
        'laboratorio_id', 'descripcion', 'stock_minimo', 'activo', 'created_by', 'updated_by',
    ];

    protected $casts = ['activo' => 'boolean', 'stock_minimo' => 'integer'];

    public const FORMAS = [
        'Tableta', 'Tableta recubierta', 'Cápsula', 'Comprimido', 'Jarabe', 'Suspensión', 'Solución oral',
        'Solución inyectable', 'Polvo para suspensión', 'Crema', 'Ungüento', 'Gel', 'Óvulo', 'Supositorio',
        'Gotas', 'Inhalador', 'Parche', 'Otro',
    ];

    public const UNIDADES = ['tableta', 'cápsula', 'comprimido', 'frasco', 'ampolla', 'vial', 'sobre', 'tubo', 'óvulo', 'supositorio', 'unidad'];

    public function laboratorio(): BelongsTo
    {
        return $this->belongsTo(Laboratorio::class);
    }

    public function presentaciones(): HasMany
    {
        return $this->hasMany(Presentacion::class);
    }

    public function lotes(): HasManyThrough
    {
        return $this->hasManyThrough(Lote::class, Presentacion::class);
    }

    public function codigosBarras(): HasManyThrough
    {
        return $this->hasManyThrough(CodigoBarras::class, Presentacion::class);
    }

    public function inventarios(): BelongsToMany
    {
        return $this->belongsToMany(Inventario::class, 'inventario_medicamento');
    }

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('activo', true);
    }

    public function scopeBuscar(Builder $q, ?string $texto): Builder
    {
        $texto = trim((string) $texto);
        if ($texto === '') {
            return $q;
        }

        return $q->where(function (Builder $w) use ($texto) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $texto).'%';
            $w->where('dci', 'ilike', $like)
                ->orWhere('nombre_comercial', 'ilike', $like)
                ->orWhereHas('codigosBarras', fn (Builder $c) => $c->where('codigo', $texto));
        });
    }

    /** Nombre corto para pantallas: "Paracetamol 500 mg Tableta". */
    public function getNombreCompletoAttribute(): string
    {
        $base = trim($this->dci.' '.$this->concentracion);
        if ($this->nombre_comercial) {
            $base .= ' ('.$this->nombre_comercial.')';
        }

        return $base;
    }

    /** ¿Tiene historial que impida borrarlo físicamente? */
    public function tieneHistorial(): bool
    {
        return $this->lotes()->exists()
            || InventarioDetalle::whereIn('presentacion_id', $this->presentaciones()->select('id'))->exists()
            || $this->inventarios()->exists();
    }
}
