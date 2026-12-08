<?php

namespace App\Services;

use App\Models\AjusteStock;
use App\Models\Lote;
use App\Models\MovimientoStock;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Único punto donde cambia el stock oficial. Cada cambio queda en movimientos_stock y en auditoría.
 */
class StockService
{
    public function __construct(private AuditoriaService $auditoria) {}

    public function registrarMovimiento(Lote $lote, string $tipo, int $cantidad, User $usuario, ?string $documento = null, ?string $motivo = null, ?AjusteStock $ajuste = null): MovimientoStock
    {
        if (! array_key_exists($tipo, MovimientoStock::TIPOS)) {
            throw new DomainException('Tipo de movimiento no válido.');
        }
        if ($cantidad === 0) {
            throw new DomainException('La cantidad del movimiento no puede ser cero.');
        }

        return DB::transaction(function () use ($lote, $tipo, $cantidad, $usuario, $documento, $motivo, $ajuste) {
            $lote = Lote::whereKey($lote->id)->lockForUpdate()->firstOrFail();
            $anterior = $lote->stock_registrado;
            $nuevo = $anterior + $cantidad;

            if ($nuevo < 0) {
                throw new DomainException("Stock insuficiente en el lote {$lote->numero_lote}: hay {$anterior} unidades.");
            }

            $lote->stock_registrado = $nuevo;
            if ($nuevo === 0 && $lote->estado === 'activo') {
                $lote->estado = 'agotado';
            } elseif ($nuevo > 0 && $lote->estado === 'agotado') {
                $lote->estado = 'activo';
            }
            $lote->save();

            $mov = MovimientoStock::create([
                'lote_id' => $lote->id,
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'stock_anterior' => $anterior,
                'stock_resultante' => $nuevo,
                'documento' => $documento,
                'motivo' => $motivo,
                'ajuste_id' => $ajuste?->id,
                'user_id' => $usuario->id,
            ]);

            $this->auditoria->registrar('stock.movimiento', $lote, "{$tipo} de {$cantidad} u. en lote {$lote->numero_lote}",
                ['stock' => $anterior], ['stock' => $nuevo, 'movimiento_id' => $mov->id], $usuario->id);

            return $mov;
        });
    }

    /**
     * Aplica un ajuste autorizado. Se aplica la diferencia encontrada (no un valor absoluto)
     * para respetar los movimientos ocurridos entre la aprobación y la autorización.
     */
    public function aplicarAjuste(AjusteStock $ajuste, User $usuario, ?string $motivo = null): AjusteStock
    {
        return DB::transaction(function () use ($ajuste, $usuario, $motivo) {
            $ajuste = AjusteStock::whereKey($ajuste->id)->lockForUpdate()->firstOrFail();
            if ($ajuste->estado !== 'pendiente') {
                throw new DomainException('El ajuste ya fue resuelto.');
            }

            $this->registrarMovimiento($ajuste->lote, 'ajuste', $ajuste->diferencia, $usuario, 'Inventario '.$ajuste->inventario->codigo,
                $motivo ?: 'Ajuste por diferencia de inventario físico', $ajuste);

            $ajuste->update(['estado' => 'aplicado', 'motivo' => $motivo, 'resuelto_por' => $usuario->id, 'resuelto_en' => now()]);
            $this->auditoria->registrar('ajuste.aplicado', $ajuste, "Ajuste {$ajuste->diferencia} u. aplicado", null, $ajuste->toArray(), $usuario->id);

            return $ajuste;
        });
    }

    public function rechazarAjuste(AjusteStock $ajuste, User $usuario, string $motivo): AjusteStock
    {
        return DB::transaction(function () use ($ajuste, $usuario, $motivo) {
            $ajuste = AjusteStock::whereKey($ajuste->id)->lockForUpdate()->firstOrFail();
            if ($ajuste->estado !== 'pendiente') {
                throw new DomainException('El ajuste ya fue resuelto.');
            }
            $ajuste->update(['estado' => 'rechazado', 'motivo' => $motivo, 'resuelto_por' => $usuario->id, 'resuelto_en' => now()]);
            $this->auditoria->registrar('ajuste.rechazado', $ajuste, $motivo, null, null, $usuario->id);

            return $ajuste;
        });
    }
}
