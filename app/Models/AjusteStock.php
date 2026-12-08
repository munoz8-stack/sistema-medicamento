<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AjusteStock extends Model
{
    protected $table = 'ajustes_stock';

    protected $fillable = [
        'inventario_id', 'inventario_detalle_id', 'lote_id', 'stock_sistema', 'stock_fisico', 'diferencia',
        'estado', 'motivo', 'solicitado_por', 'resuelto_por', 'resuelto_en',
    ];

    protected $casts = ['resuelto_en' => 'datetime'];

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(Inventario::class);
    }

    public function detalle(): BelongsTo
    {
        return $this->belongsTo(InventarioDetalle::class, 'inventario_detalle_id');
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }

    public function resolutor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }
}
