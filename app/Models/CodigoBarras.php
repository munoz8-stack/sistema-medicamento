<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodigoBarras extends Model
{
    protected $table = 'codigos_barras';

    protected $fillable = ['presentacion_id', 'codigo', 'tipo', 'principal'];

    protected $casts = ['principal' => 'boolean'];

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }
}
