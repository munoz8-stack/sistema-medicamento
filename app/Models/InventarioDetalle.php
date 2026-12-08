<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class InventarioDetalle extends Model
{
    protected $fillable = [
        'inventario_id', 'presentacion_id', 'lote_id', 'unidades_por_caja', 'cajas_cerradas',
        'unidades_abiertas', 'total_unidades', 'stock_registrado', 'diferencia',
    ];

    protected $casts = [
        'unidades_por_caja' => 'integer',
        'cajas_cerradas' => 'integer',
        'unidades_abiertas' => 'integer',
        'total_unidades' => 'integer',
        'stock_registrado' => 'integer',
        'diferencia' => 'integer',
    ];

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(Inventario::class);
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function cajasAbiertas(): HasMany
    {
        return $this->hasMany(CajaAbierta::class)->orderBy('id');
    }

    public function ajuste(): HasOne
    {
        return $this->hasOne(AjusteStock::class);
    }

    /** verde = coincide, rojo = faltante, amarillo = sobrante */
    public function semaforo(): string
    {
        if ($this->diferencia === null) {
            return 'gris';
        }

        return $this->diferencia === 0 ? 'verde' : ($this->diferencia < 0 ? 'rojo' : 'amarillo');
    }
}
