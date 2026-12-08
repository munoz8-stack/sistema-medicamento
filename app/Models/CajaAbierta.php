<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CajaAbierta extends Model
{
    protected $table = 'cajas_abiertas';

    protected $fillable = ['uuid', 'inventario_detalle_id', 'identificador', 'unidades_restantes', 'registrado_por'];

    protected $casts = ['unidades_restantes' => 'integer'];

    public function detalle(): BelongsTo
    {
        return $this->belongsTo(InventarioDetalle::class, 'inventario_detalle_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
