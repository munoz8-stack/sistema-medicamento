<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de existencias oficiales agregadas (solo lectura).
 */
class StockConsultaService
{
    /** Stock vigente (lotes no vencidos) por medicamento activo. */
    public function stockPorMedicamento(): Collection
    {
        return collect(DB::select(<<<'SQL'
            SELECT m.id, m.dci, m.concentracion, m.nombre_comercial, m.forma_farmaceutica, m.unidad_medida, m.stock_minimo,
                   COALESCE(SUM(l.stock_registrado) FILTER (WHERE l.fecha_vencimiento >= CURRENT_DATE AND l.estado <> 'retirado'), 0)::int AS stock
            FROM medicamentos m
            LEFT JOIN presentaciones p ON p.medicamento_id = m.id
            LEFT JOIN lotes l ON l.presentacion_id = p.id
            WHERE m.activo = true
            GROUP BY m.id
            ORDER BY m.dci
        SQL));
    }

    public function stockBajo(): Collection
    {
        return $this->stockPorMedicamento()->filter(fn ($m) => $m->stock_minimo > 0 && $m->stock < $m->stock_minimo)->values();
    }
}
