<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperacionSync extends Model
{
    protected $table = 'operaciones_sync';

    protected $fillable = [
        'uuid', 'user_id', 'inventario_id', 'tipo', 'estado', 'mensaje', 'payload', 'respuesta', 'offline', 'creada_en_cliente',
    ];

    protected $casts = [
        'payload' => 'array',
        'respuesta' => 'array',
        'offline' => 'boolean',
        'creada_en_cliente' => 'datetime',
    ];
}
