<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Escaneo extends Model
{
    protected $fillable = [
        'uuid', 'inventario_id', 'inventario_detalle_id', 'presentacion_id', 'codigo_leido', 'formato',
        'resultado', 'cantidad', 'deshecho', 'deshecho_en', 'offline', 'escaneado_en', 'user_id',
    ];

    protected $casts = [
        'deshecho' => 'boolean',
        'offline' => 'boolean',
        'escaneado_en' => 'datetime',
        'deshecho_en' => 'datetime',
        'cantidad' => 'integer',
    ];

    public function inventario(): BelongsTo
    {
        return $this->belongsTo(Inventario::class);
    }

    public function detalle(): BelongsTo
    {
        return $this->belongsTo(InventarioDetalle::class, 'inventario_detalle_id');
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
