<?php

namespace App\Services;

use App\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Registro centralizado de acciones importantes (quién, qué, cuándo, desde dónde).
 */
class AuditoriaService
{
    public function registrar(string $accion, ?Model $entidad = null, ?string $descripcion = null, ?array $antes = null, ?array $despues = null, ?int $userId = null): Auditoria
    {
        return Auditoria::create([
            'user_id' => $userId ?? Auth::id(),
            'accion' => $accion,
            'entidad' => $entidad ? class_basename($entidad) : null,
            'entidad_id' => $entidad?->getKey(),
            'descripcion' => $descripcion ? mb_substr($descripcion, 0, 255) : null,
            'datos_anteriores' => $antes,
            'datos_nuevos' => $despues,
            'ip' => Request::ip(),
            'user_agent' => mb_substr((string) Request::userAgent(), 0, 255),
        ]);
    }
}
