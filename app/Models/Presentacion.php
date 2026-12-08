<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Presentacion extends Model
{
    protected $table = 'presentaciones';

    protected $fillable = ['medicamento_id', 'descripcion', 'unidades_por_caja', 'activo'];

    protected $casts = ['activo' => 'boolean', 'unidades_por_caja' => 'integer'];

    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medicamento::class);
    }

    public function codigosBarras(): HasMany
    {
        return $this->hasMany(CodigoBarras::class);
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(Lote::class);
    }

    public function lotesVigentes(): HasMany
    {
        return $this->lotes()->where('estado', 'activo')->orderBy('fecha_vencimiento');
    }
}
