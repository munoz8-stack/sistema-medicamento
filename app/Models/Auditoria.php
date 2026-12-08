<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Auditoria extends Model
{
    protected $table = 'auditoria';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'accion', 'entidad', 'entidad_id', 'descripcion', 'datos_anteriores', 'datos_nuevos', 'ip', 'user_agent'];

    protected $casts = ['datos_anteriores' => 'array', 'datos_nuevos' => 'array'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
