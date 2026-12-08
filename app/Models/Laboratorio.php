<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Laboratorio extends Model
{
    protected $fillable = ['nombre', 'pais', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function medicamentos(): HasMany
    {
        return $this->hasMany(Medicamento::class);
    }
}
