<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoStock extends Model
{
    protected $table = 'movimientos_stock';

    public const TIPOS = ['inicial' => 'Stock inicial', 'ingreso' => 'Ingreso', 'salida' => 'Salida', 'ajuste' => 'Ajuste de inventario'];

    protected $fillable = ['lote_id', 'tipo', 'cantidad', 'stock_anterior', 'stock_resultante', 'documento', 'motivo', 'ajuste_id', 'user_id'];

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
