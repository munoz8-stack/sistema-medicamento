<?php

namespace App\Services;

use App\Models\AjusteStock;
use App\Models\CajaAbierta;
use App\Models\Escaneo;
use App\Models\Inventario;
use App\Models\InventarioDetalle;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\OperacionSync;
use App\Models\Presentacion;
use App\Models\User;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lógica de negocio del inventario físico.
 *
 * Todas las operaciones de conteo que llegan desde el celular (en línea o diferidas por falta de
 * conexión) pasan por procesarOperacion(), que es idempotente por uuid: si una operación llega dos
 * veces se devuelve la respuesta original y no se vuelve a contar.
 */
class InventarioService
{
    public const TIPOS_OPERACION = ['escaneo', 'deshacer', 'caja_abierta', 'caja_abierta_editar', 'caja_abierta_eliminar', 'corregir_cajas'];

    public function __construct(
        private BarcodeService $barcodes,
        private AuditoriaService $auditoria,
        private ConfiguracionService $config,
    ) {}

    /* =====================================================================
     |  Cálculo (Módulo 7)
     * ===================================================================== */

    /** TOTAL = (CAJAS CERRADAS × UNIDADES POR CAJA) + UNIDADES DE CAJAS ABIERTAS */
    public static function calcularTotal(int $cajasCerradas, int $unidadesPorCaja, int $unidadesAbiertas): int
    {
        if ($cajasCerradas < 0 || $unidadesPorCaja < 0 || $unidadesAbiertas < 0) {
            throw new DomainException('Las cantidades no pueden ser negativas.');
        }

        return $cajasCerradas * $unidadesPorCaja + $unidadesAbiertas;
    }

    /** DIFERENCIA = STOCK FÍSICO − STOCK REGISTRADO */
    public static function calcularDiferencia(int $stockFisico, int $stockRegistrado): int
    {
        return $stockFisico - $stockRegistrado;
    }

    public function recalcular(InventarioDetalle $detalle): InventarioDetalle
    {
        $detalle->unidades_abiertas = (int) $detalle->cajasAbiertas()->sum('unidades_restantes');
        $detalle->total_unidades = self::calcularTotal($detalle->cajas_cerradas, $detalle->unidades_por_caja, $detalle->unidades_abiertas);
        if ($detalle->stock_registrado !== null) {
            $detalle->diferencia = self::calcularDiferencia($detalle->total_unidades, $detalle->stock_registrado);
        }
        $detalle->save();

        return $detalle;
    }

    /* =====================================================================
     |  Ciclo de vida del inventario (Módulo 6)
     * ===================================================================== */

    public function crear(User $usuario, string $alcance, array $medicamentoIds = [], ?string $observaciones = null): Inventario
    {
        return DB::transaction(function () use ($usuario, $alcance, $medicamentoIds, $observaciones) {
            DB::select('SELECT pg_advisory_xact_lock(7301)'); // serializa la numeración
            $anio = now()->year;
            $ultimo = Inventario::where('codigo', 'like', "INV-{$anio}-%")->orderByDesc('codigo')->value('codigo');
            $numero = $ultimo ? ((int) substr($ultimo, -4)) + 1 : 1;

            $inventario = Inventario::create([
                'codigo' => sprintf('INV-%d-%04d', $anio, $numero),
                'alcance' => $alcance,
                'fecha_inicio' => now(),
                'responsable_id' => $usuario->id,
                'estado' => Inventario::EN_PROCESO,
                'observaciones' => $observaciones,
            ]);

            if ($alcance === 'parcial') {
                $ids = Medicamento::activos()->whereIn('id', $medicamentoIds)->pluck('id');
                if ($ids->isEmpty()) {
                    throw new DomainException('Seleccione al menos un medicamento para el inventario parcial.');
                }
                $inventario->medicamentos()->sync($ids);
            }

            $this->auditoria->registrar('inventario.creado', $inventario, "Inventario {$inventario->codigo} ({$alcance})", null, null, $usuario->id);

            return $inventario;
        });
    }

    /**
     * Cierra el conteo: guarda una foto del stock oficial de cada lote, calcula diferencias
     * y envía el inventario a revisión. Las operaciones pendientes de sincronizar lo impiden.
     */
    public function finalizar(Inventario $inventario, User $usuario, int $operacionesPendientes = 0, ?string $observaciones = null): Inventario
    {
        if ($operacionesPendientes > 0) {
            throw new DomainException("Hay {$operacionesPendientes} operación(es) sin sincronizar en el celular. Conéctese a internet y espere la sincronización antes de finalizar.");
        }

        return DB::transaction(function () use ($inventario, $usuario, $observaciones) {
            $inventario = Inventario::whereKey($inventario->id)->lockForUpdate()->firstOrFail();
            $this->exigirEstado($inventario, [Inventario::EN_PROCESO]);

            // Lotes con stock oficial que no fueron contados: se agregan con conteo 0 (faltante total).
            $presentaciones = $this->presentacionesDelAlcance($inventario);
            $lotesConStock = Lote::whereIn('presentacion_id', $presentaciones)->where('stock_registrado', '>', 0)->with('presentacion')->get();
            foreach ($lotesConStock as $lote) {
                InventarioDetalle::firstOrCreate(
                    ['inventario_id' => $inventario->id, 'presentacion_id' => $lote->presentacion_id, 'lote_id' => $lote->id],
                    ['unidades_por_caja' => $lote->presentacion->unidades_por_caja]
                );
            }

            $detalles = $inventario->detalles()->with('lote')->get();
            foreach ($detalles as $detalle) {
                $registrado = $detalle->lote?->stock_registrado ?? 0;
                if ($detalle->total_unidades === 0 && $registrado === 0) {
                    $detalle->cajasAbiertas()->delete();
                    $detalle->delete(); // renglón vacío (p. ej. escaneo deshecho)

                    continue;
                }
                $detalle->stock_registrado = $registrado;
                $detalle->diferencia = self::calcularDiferencia($detalle->total_unidades, $registrado);
                $detalle->save();
            }

            $inventario->update([
                'estado' => Inventario::PENDIENTE,
                'fecha_fin' => now(),
                'observaciones' => $observaciones ?: $inventario->observaciones,
            ]);
            $this->auditoria->registrar('inventario.finalizado', $inventario, "Conteo finalizado y enviado a revisión", null, null, $usuario->id);

            return $inventario;
        });
    }

    /**
     * Aprueba el inventario. Las diferencias NO modifican el stock: generan ajustes pendientes
     * que un administrador debe autorizar.
     */
    public function aprobar(Inventario $inventario, User $revisor, ?string $observacion = null): Inventario
    {
        return DB::transaction(function () use ($inventario, $revisor, $observacion) {
            $inventario = Inventario::whereKey($inventario->id)->lockForUpdate()->firstOrFail();
            $this->exigirEstado($inventario, [Inventario::PENDIENTE]);

            $inventario->update([
                'estado' => Inventario::APROBADO,
                'revisado_por' => $revisor->id,
                'fecha_revision' => now(),
                'observacion_revision' => $observacion,
            ]);

            $detalles = $inventario->detalles()->whereNotNull('lote_id')->where('diferencia', '!=', 0)->get();
            foreach ($detalles as $d) {
                AjusteStock::create([
                    'inventario_id' => $inventario->id,
                    'inventario_detalle_id' => $d->id,
                    'lote_id' => $d->lote_id,
                    'stock_sistema' => $d->stock_registrado,
                    'stock_fisico' => $d->total_unidades,
                    'diferencia' => $d->diferencia,
                    'estado' => 'pendiente',
                    'solicitado_por' => $revisor->id,
                ]);
            }

            $this->auditoria->registrar('inventario.aprobado', $inventario, "Aprobado. Ajustes pendientes: {$detalles->count()}", null, null, $revisor->id);

            return $inventario;
        });
    }

    public function observar(Inventario $inventario, User $revisor, string $observacion): Inventario
    {
        return $this->cambiarEstado($inventario, $revisor, [Inventario::PENDIENTE], Inventario::OBSERVADO, 'inventario.observado', $observacion, true);
    }

    public function anular(Inventario $inventario, User $usuario, string $motivo): Inventario
    {
        return $this->cambiarEstado($inventario, $usuario, [Inventario::EN_PROCESO, Inventario::PENDIENTE, Inventario::OBSERVADO], Inventario::ANULADO, 'inventario.anulado', $motivo, true);
    }

    /** Un inventario observado vuelve a "en proceso" para corregir el conteo. */
    public function reabrir(Inventario $inventario, User $usuario): Inventario
    {
        return DB::transaction(function () use ($inventario, $usuario) {
            $inventario = Inventario::whereKey($inventario->id)->lockForUpdate()->firstOrFail();
            $this->exigirEstado($inventario, [Inventario::OBSERVADO]);
            $inventario->detalles()->update(['stock_registrado' => null, 'diferencia' => null]);
            $inventario->update(['estado' => Inventario::EN_PROCESO, 'fecha_fin' => null]);
            $this->auditoria->registrar('inventario.reabierto', $inventario, 'Reabierto para corregir observaciones', null, null, $usuario->id);

            return $inventario;
        });
    }

    private function cambiarEstado(Inventario $inventario, User $usuario, array $desde, string $hacia, string $accion, ?string $texto, bool $esRevision): Inventario
    {
        return DB::transaction(function () use ($inventario, $usuario, $desde, $hacia, $accion, $texto, $esRevision) {
            $inventario = Inventario::whereKey($inventario->id)->lockForUpdate()->firstOrFail();
            $this->exigirEstado($inventario, $desde);
            $anterior = $inventario->estado;
            $datos = ['estado' => $hacia];
            if ($esRevision) {
                $datos += ['revisado_por' => $usuario->id, 'fecha_revision' => now(), 'observacion_revision' => $texto];
            }
            $inventario->update($datos);
            $this->auditoria->registrar($accion, $inventario, $texto, ['estado' => $anterior], ['estado' => $hacia], $usuario->id);

            return $inventario;
        });
    }

    private function exigirEstado(Inventario $inventario, array $estados): void
    {
        if (! in_array($inventario->estado, $estados, true)) {
            throw new DomainException("Operación no permitida: el inventario {$inventario->codigo} está «{$inventario->estado_texto}».");
        }
    }

    /** IDs de presentaciones que abarca el inventario. */
    public function presentacionesDelAlcance(Inventario $inventario)
    {
        $q = Presentacion::query()->select('presentaciones.id');
        if ($inventario->alcance === 'parcial') {
            $q->whereIn('medicamento_id', $inventario->medicamentos()->select('medicamentos.id'));
        } else {
            $q->whereHas('medicamento', fn ($m) => $m->where('activo', true));
        }

        return $q->pluck('id');
    }

    /* =====================================================================
     |  Operaciones de conteo (Módulos 3 y 4) — idempotentes
     * ===================================================================== */

    /**
     * Procesa una operación enviada por el celular. Devuelve siempre un arreglo con:
     * uuid, estado (aplicada | rechazada | conflicto | requiere_lote), mensaje y datos del resultado.
     */
    public function procesarOperacion(Inventario $inventario, User $usuario, array $op): array
    {
        $uuid = (string) ($op['uuid'] ?? '');
        $tipo = (string) ($op['tipo'] ?? '');
        $datos = (array) ($op['datos'] ?? []);
        $offline = (bool) ($op['offline'] ?? false);
        $creadaEn = $this->fechaCliente($op['creada_en'] ?? null);

        if (! Str::isUuid($uuid)) {
            return ['uuid' => $uuid, 'estado' => 'rechazada', 'mensaje' => 'Identificador de operación inválido.'];
        }

        // Control de duplicados: la misma operación nunca se aplica dos veces.
        if ($previa = OperacionSync::where('uuid', $uuid)->first()) {
            return ($previa->respuesta ?? ['uuid' => $uuid, 'estado' => $previa->estado, 'mensaje' => $previa->mensaje]) + ['duplicada' => true];
        }

        if (! in_array($tipo, self::TIPOS_OPERACION, true)) {
            return $this->guardarOperacion($inventario, $usuario, $uuid, $tipo, $op, $offline, $creadaEn, ['uuid' => $uuid, 'estado' => 'rechazada', 'mensaje' => 'Tipo de operación desconocido.']);
        }

        try {
            return DB::transaction(function () use ($inventario, $usuario, $uuid, $tipo, $datos, $op, $offline, $creadaEn) {
                // Bloqueo de la cabecera: serializa operaciones de varios celulares sobre el mismo inventario.
                $inv = Inventario::whereKey($inventario->id)->lockForUpdate()->firstOrFail();

                if (! $inv->esEditable()) {
                    return $this->guardarOperacion($inv, $usuario, $uuid, $tipo, $op, $offline, $creadaEn, [
                        'uuid' => $uuid, 'estado' => 'conflicto',
                        'mensaje' => "El inventario ya no está en proceso (estado: {$inv->estado_texto}). La operación no se aplicó.",
                    ]);
                }

                $resultado = match ($tipo) {
                    'escaneo' => $this->escanear($inv, $usuario, $uuid, $datos, $offline, $creadaEn),
                    'deshacer' => $this->deshacer($inv, $usuario, $datos),
                    'caja_abierta' => $this->registrarCajaAbierta($inv, $usuario, $uuid, $datos),
                    'caja_abierta_editar' => $this->editarCajaAbierta($inv, $usuario, $datos),
                    'caja_abierta_eliminar' => $this->eliminarCajaAbierta($inv, $usuario, $datos),
                    'corregir_cajas' => $this->corregirCajas($inv, $usuario, $uuid, $datos, $offline, $creadaEn),
                };
                $resultado = ['uuid' => $uuid] + $resultado;

                // "requiere_lote" no se guarda: el celular reenviará el mismo uuid con el lote elegido.
                if ($resultado['estado'] === 'requiere_lote') {
                    return $resultado;
                }

                return $this->guardarOperacion($inv, $usuario, $uuid, $tipo, $op, $offline, $creadaEn, $resultado);
            });
        } catch (DomainException $e) {
            return $this->guardarOperacion($inventario, $usuario, $uuid, $tipo, $op, $offline, $creadaEn, ['uuid' => $uuid, 'estado' => 'rechazada', 'mensaje' => $e->getMessage()]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' && ($previa = OperacionSync::where('uuid', $uuid)->first())) {
                return ($previa->respuesta ?? []) + ['duplicada' => true];
            }
            throw $e;
        }
    }

    private function guardarOperacion(Inventario $inv, User $usuario, string $uuid, string $tipo, array $op, bool $offline, ?Carbon $creadaEn, array $respuesta): array
    {
        try {
            OperacionSync::create([
                'uuid' => $uuid,
                'user_id' => $usuario->id,
                'inventario_id' => $inv->id,
                'tipo' => mb_substr($tipo ?: 'desconocido', 0, 30),
                'estado' => in_array($respuesta['estado'], ['aplicada', 'rechazada', 'conflicto'], true) ? $respuesta['estado'] : 'aplicada',
                'mensaje' => isset($respuesta['mensaje']) ? mb_substr($respuesta['mensaje'], 0, 255) : null,
                'payload' => $op,
                'respuesta' => $respuesta,
                'offline' => $offline,
                'creada_en_cliente' => $creadaEn,
            ]);
        } catch (QueryException $e) {
            if ($e->getCode() !== '23505') {
                throw $e;
            }
        }

        return $respuesta;
    }

    private function fechaCliente($valor): ?Carbon
    {
        try {
            $f = $valor ? Carbon::parse($valor) : null;

            return $f && $f->lte(now()->addMinutes(10)) ? $f->setTimezone(config('app.timezone')) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Lectura de una caja cerrada: identifica el producto y suma una caja a su presentación y lote. */
    private function escanear(Inventario $inv, User $usuario, string $uuid, array $datos, bool $offline, ?Carbon $creadaEn): array
    {
        $codigo = $this->barcodes->normalizar($datos['codigo'] ?? '');
        $formato = $datos['formato'] ?? null;
        $validacion = $this->barcodes->validar($codigo, $formato);
        $base = ['uuid' => $uuid, 'inventario_id' => $inv->id, 'codigo_leido' => mb_substr($codigo, 0, 64), 'formato' => $formato ? mb_substr($formato, 0, 20) : null,
            'offline' => $offline, 'escaneado_en' => $creadaEn ?? now(), 'user_id' => $usuario->id];

        if (! $validacion['valido']) {
            Escaneo::create($base + ['resultado' => 'invalido', 'cantidad' => 0]);

            return ['estado' => 'aplicada', 'resultado' => 'invalido', 'codigo' => $codigo, 'mensaje' => $validacion['mensaje']];
        }

        $cb = $this->barcodes->buscar($codigo);
        if (! $cb) {
            Escaneo::create($base + ['resultado' => 'desconocido', 'cantidad' => 0]);

            return [
                'estado' => 'aplicada', 'resultado' => 'desconocido', 'codigo' => $codigo, 'tipo_codigo' => $validacion['tipo'],
                'mensaje' => "El código {$codigo} no está registrado en el catálogo.",
                'puede_registrar' => $usuario->tienePermiso('medicamentos.gestionar'),
            ];
        }

        $presentacion = $cb->presentacion;
        $lote = $this->resolverLote($presentacion, $datos);
        if ($lote === false) {
            return [
                'estado' => 'requiere_lote', 'resultado' => 'requiere_lote', 'codigo' => $codigo,
                'mensaje' => 'Este medicamento tiene varios lotes. Indique el lote de la caja.',
                'producto' => $this->productoDto($presentacion, $codigo),
                'lotes' => $presentacion->lotesVigentes()->get()->map(fn ($l) => $this->loteDto($l))->values(),
            ];
        }

        $avisos = $this->avisos($inv, $presentacion, $lote);
        $detalle = $this->obtenerDetalle($inv, $presentacion, $lote);
        $detalle->cajas_cerradas += 1;
        $this->recalcular($detalle);

        Escaneo::create($base + ['resultado' => 'contado', 'cantidad' => 1, 'presentacion_id' => $presentacion->id, 'inventario_detalle_id' => $detalle->id]);

        return [
            'estado' => 'aplicada', 'resultado' => 'contado', 'codigo' => $codigo,
            'mensaje' => 'Caja contabilizada.',
            'avisos' => $avisos,
            'producto' => $this->productoDto($presentacion, $codigo),
            'detalle' => $this->detalleDto($detalle->fresh(['presentacion.medicamento', 'lote', 'cajasAbiertas'])),
        ];
    }

    /**
     * Determina el lote de la caja sin adivinar:
     *  - si el celular envía lote_id, se valida que pertenezca a la presentación;
     *  - si se indicó "sin_lote", se cuenta sin lote;
     *  - si hay un único lote vigente se usa ese; si no hay lotes, sin lote;
     *  - si hay varios, se devuelve false para que el usuario elija.
     */
    private function resolverLote(Presentacion $presentacion, array $datos): Lote|null|false
    {
        if (! empty($datos['lote_id'])) {
            $lote = Lote::where('presentacion_id', $presentacion->id)->find($datos['lote_id']);
            if (! $lote) {
                throw new DomainException('El lote indicado no corresponde a este medicamento.');
            }

            return $lote;
        }
        if (! empty($datos['sin_lote'])) {
            return null;
        }
        $vigentes = $presentacion->lotesVigentes()->get();

        return match ($vigentes->count()) {
            0 => null,
            1 => $vigentes->first(),
            default => false,
        };
    }

    private function avisos(Inventario $inv, Presentacion $presentacion, ?Lote $lote): array
    {
        $avisos = [];
        $med = $presentacion->medicamento;
        if (! $med->activo || ! $presentacion->activo) {
            $avisos[] = 'El medicamento o la presentación están desactivados en el catálogo.';
        }
        if ($lote && $lote->estaVencido()) {
            $avisos[] = "El lote {$lote->numero_lote} está VENCIDO ({$lote->fecha_vencimiento->format('d/m/Y')}).";
        } elseif ($lote && $lote->diasParaVencer() <= $this->config->int('dias_alerta_vencimiento')) {
            $avisos[] = "El lote {$lote->numero_lote} vence en {$lote->diasParaVencer()} días.";
        }
        if (! $lote) {
            $avisos[] = 'Contabilizado sin lote. Registre el lote para un control correcto.';
        }
        if ($inv->alcance === 'parcial' && ! $inv->medicamentos()->whereKey($med->id)->exists()) {
            $inv->medicamentos()->attach($med->id);
            $avisos[] = 'El medicamento no estaba en la lista del inventario parcial y se agregó.';
        }

        return $avisos;
    }

    private function obtenerDetalle(Inventario $inv, Presentacion $presentacion, ?Lote $lote): InventarioDetalle
    {
        $detalle = InventarioDetalle::where('inventario_id', $inv->id)
            ->where('presentacion_id', $presentacion->id)
            ->where('lote_id', $lote?->id)
            ->lockForUpdate()
            ->first();

        return $detalle ?? InventarioDetalle::create([
            'inventario_id' => $inv->id,
            'presentacion_id' => $presentacion->id,
            'lote_id' => $lote?->id,
            'unidades_por_caja' => $presentacion->unidades_por_caja,
            'cajas_cerradas' => 0,
            'unidades_abiertas' => 0,
            'total_unidades' => 0,
        ]);
    }

    /** Deshace un escaneo (el indicado o el último del usuario en este inventario). */
    private function deshacer(Inventario $inv, User $usuario, array $datos): array
    {
        $q = Escaneo::where('inventario_id', $inv->id)->whereIn('resultado', ['contado', 'manual']);
        if (! empty($datos['escaneo_uuid'])) {
            $escaneo = $q->where('uuid', $datos['escaneo_uuid'])->lockForUpdate()->first();
            if (! $escaneo) {
                throw new DomainException('No se encontró el escaneo que se intenta deshacer.');
            }
        } else {
            $escaneo = $q->where('user_id', $usuario->id)->where('deshecho', false)->orderByDesc('id')->lockForUpdate()->first();
            if (! $escaneo) {
                throw new DomainException('No hay escaneos para deshacer.');
            }
        }

        if ($escaneo->deshecho) {
            return ['estado' => 'conflicto', 'mensaje' => 'Ese escaneo ya había sido deshecho.'];
        }

        $detalle = InventarioDetalle::whereKey($escaneo->inventario_detalle_id)->lockForUpdate()->first();
        if (! $detalle) {
            throw new DomainException('El renglón del inventario ya no existe.');
        }
        $nuevo = $detalle->cajas_cerradas - $escaneo->cantidad;
        if ($nuevo < 0) {
            throw new DomainException('No se puede deshacer: el conteo quedaría negativo.');
        }
        $detalle->cajas_cerradas = $nuevo;
        $this->recalcular($detalle);
        $escaneo->update(['deshecho' => true, 'deshecho_en' => now()]);

        return [
            'estado' => 'aplicada', 'resultado' => 'deshecho', 'escaneo_uuid' => $escaneo->uuid,
            'mensaje' => 'Se deshizo el último escaneo.',
            'detalle' => $this->detalleDto($detalle->fresh(['presentacion.medicamento', 'lote', 'cajasAbiertas'])),
        ];
    }

    /** Corrección manual del número de cajas cerradas antes de finalizar. */
    private function corregirCajas(Inventario $inv, User $usuario, string $uuid, array $datos, bool $offline, ?Carbon $creadaEn): array
    {
        $detalle = InventarioDetalle::where('inventario_id', $inv->id)->whereKey($datos['detalle_id'] ?? 0)->lockForUpdate()->first();
        $cajas = $datos['cajas'] ?? null;
        if (! $detalle) {
            throw new DomainException('Renglón de inventario no encontrado.');
        }
        if (! is_numeric($cajas) || (int) $cajas != $cajas || (int) $cajas < 0 || (int) $cajas > 100000) {
            throw new DomainException('El número de cajas debe ser un entero entre 0 y 100000.');
        }
        $delta = (int) $cajas - $detalle->cajas_cerradas;
        if ($delta === 0) {
            return ['estado' => 'aplicada', 'resultado' => 'sin_cambios', 'mensaje' => 'Sin cambios.', 'detalle' => $this->detalleDto($detalle->load(['presentacion.medicamento', 'lote', 'cajasAbiertas']))];
        }
        $antes = $detalle->cajas_cerradas;
        $detalle->cajas_cerradas = (int) $cajas;
        $this->recalcular($detalle);

        Escaneo::create([
            'uuid' => $uuid, 'inventario_id' => $inv->id, 'inventario_detalle_id' => $detalle->id, 'presentacion_id' => $detalle->presentacion_id,
            'codigo_leido' => 'CORRECCION', 'resultado' => 'manual', 'cantidad' => $delta, 'offline' => $offline,
            'escaneado_en' => $creadaEn ?? now(), 'user_id' => $usuario->id,
        ]);
        $this->auditoria->registrar('inventario.correccion_cajas', $detalle, mb_substr((string) ($datos['motivo'] ?? 'Corrección manual'), 0, 200),
            ['cajas_cerradas' => $antes], ['cajas_cerradas' => (int) $cajas], $usuario->id);

        return ['estado' => 'aplicada', 'resultado' => 'corregido', 'mensaje' => 'Cantidad de cajas corregida.',
            'detalle' => $this->detalleDto($detalle->fresh(['presentacion.medicamento', 'lote', 'cajasAbiertas']))];
    }

    private function registrarCajaAbierta(Inventario $inv, User $usuario, string $uuid, array $datos): array
    {
        $presentacion = Presentacion::with('medicamento')->find($datos['presentacion_id'] ?? 0);
        if (! $presentacion) {
            throw new DomainException('Seleccione un medicamento y presentación válidos.');
        }
        $unidades = $this->validarUnidades($datos['unidades'] ?? null, $presentacion->unidades_por_caja);

        $lote = null;
        if (! empty($datos['lote_id'])) {
            $lote = Lote::where('presentacion_id', $presentacion->id)->find($datos['lote_id']);
            if (! $lote) {
                throw new DomainException('El lote indicado no corresponde a este medicamento.');
            }
        } elseif ($presentacion->lotes()->exists() && empty($datos['sin_lote'])) {
            throw new DomainException('Indique el lote de la caja abierta (no se asume que todas las cajas sean del mismo lote).');
        }

        $avisos = $this->avisos($inv, $presentacion, $lote);
        $detalle = $this->obtenerDetalle($inv, $presentacion, $lote);
        $identificador = trim((string) ($datos['identificador'] ?? ''));
        if ($identificador === '') {
            $n = $detalle->cajasAbiertas()->count() + 1;
            do {
                $identificador = 'CA-'.$n++;
            } while ($detalle->cajasAbiertas()->where('identificador', $identificador)->exists());
        } elseif ($detalle->cajasAbiertas()->where('identificador', $identificador)->exists()) {
            throw new DomainException("Ya existe una caja abierta «{$identificador}» para este lote.");
        }

        $caja = CajaAbierta::create([
            'uuid' => $uuid,
            'inventario_detalle_id' => $detalle->id,
            'identificador' => mb_substr($identificador, 0, 40),
            'unidades_restantes' => $unidades,
            'registrado_por' => $usuario->id,
        ]);
        $this->recalcular($detalle);

        return ['estado' => 'aplicada', 'resultado' => 'caja_abierta', 'mensaje' => "Caja abierta {$caja->identificador}: {$unidades} unidades.",
            'avisos' => $avisos, 'caja_uuid' => $caja->uuid,
            'detalle' => $this->detalleDto($detalle->fresh(['presentacion.medicamento', 'lote', 'cajasAbiertas']))];
    }

    private function editarCajaAbierta(Inventario $inv, User $usuario, array $datos): array
    {
        $caja = $this->cajaDelInventario($inv, $datos['caja_uuid'] ?? '');
        $detalle = $caja->detalle;
        $unidades = $this->validarUnidades($datos['unidades'] ?? null, $detalle->unidades_por_caja);
        $antes = $caja->only(['identificador', 'unidades_restantes']);
        $caja->unidades_restantes = $unidades;
        if (! empty($datos['identificador'])) {
            $id = mb_substr(trim($datos['identificador']), 0, 40);
            if ($detalle->cajasAbiertas()->where('identificador', $id)->where('id', '!=', $caja->id)->exists()) {
                throw new DomainException("Ya existe una caja abierta «{$id}» para este lote.");
            }
            $caja->identificador = $id;
        }
        $caja->save();
        $this->recalcular($detalle);
        $this->auditoria->registrar('caja_abierta.editada', $caja, null, $antes, $caja->only(['identificador', 'unidades_restantes']), $usuario->id);

        return ['estado' => 'aplicada', 'resultado' => 'caja_editada', 'mensaje' => 'Caja abierta actualizada.',
            'detalle' => $this->detalleDto($detalle->fresh(['presentacion.medicamento', 'lote', 'cajasAbiertas']))];
    }

    private function eliminarCajaAbierta(Inventario $inv, User $usuario, array $datos): array
    {
        $caja = $this->cajaDelInventario($inv, $datos['caja_uuid'] ?? '');
        $detalle = $caja->detalle;
        $this->auditoria->registrar('caja_abierta.eliminada', $caja, null, $caja->toArray(), null, $usuario->id);
        $caja->delete();
        $this->recalcular($detalle);

        return ['estado' => 'aplicada', 'resultado' => 'caja_eliminada', 'mensaje' => 'Caja abierta eliminada.',
            'detalle' => $this->detalleDto($detalle->fresh(['presentacion.medicamento', 'lote', 'cajasAbiertas']))];
    }

    private function cajaDelInventario(Inventario $inv, string $uuid): CajaAbierta
    {
        $caja = CajaAbierta::where('uuid', $uuid)
            ->whereHas('detalle', fn ($d) => $d->where('inventario_id', $inv->id))
            ->lockForUpdate()->first();
        if (! $caja) {
            throw new DomainException('La caja abierta no existe en este inventario.');
        }

        return $caja;
    }

    private function validarUnidades($valor, int $capacidad): int
    {
        if (! is_numeric($valor) || (int) $valor != $valor) {
            throw new DomainException('Ingrese un número entero de unidades.');
        }
        $unidades = (int) $valor;
        if ($unidades < 1) {
            throw new DomainException('Las unidades restantes deben ser mayores a cero (no se aceptan negativos ni cajas vacías).');
        }
        if ($unidades > $capacidad) {
            throw new DomainException("La caja abierta no puede tener más de {$capacidad} unidades (capacidad de la presentación).");
        }

        return $unidades;
    }

    /* =====================================================================
     |  Representaciones para la interfaz / API
     * ===================================================================== */

    public function productoDto(Presentacion $p, ?string $codigo = null): array
    {
        $m = $p->medicamento;

        return [
            'presentacion_id' => $p->id,
            'medicamento_id' => $m->id,
            'nombre' => $m->nombre_completo,
            'dci' => $m->dci,
            'nombre_comercial' => $m->nombre_comercial,
            'concentracion' => $m->concentracion,
            'forma_farmaceutica' => $m->forma_farmaceutica,
            'unidad_medida' => $m->unidad_medida,
            'presentacion' => $p->descripcion,
            'unidades_por_caja' => $p->unidades_por_caja,
            'codigo' => $codigo,
        ];
    }

    public function loteDto(Lote $l): array
    {
        return [
            'id' => $l->id,
            'numero' => $l->numero_lote,
            'vencimiento' => $l->fecha_vencimiento->format('Y-m-d'),
            'vencido' => $l->estaVencido(),
        ];
    }

    public function detalleDto(InventarioDetalle $d): array
    {
        return [
            'id' => $d->id,
            'clave' => $d->presentacion_id.'|'.($d->lote_id ?? 'x'),
            'presentacion_id' => $d->presentacion_id,
            'lote_id' => $d->lote_id,
            'producto' => $this->productoDto($d->presentacion),
            'lote' => $d->lote ? $this->loteDto($d->lote) : null,
            'unidades_por_caja' => $d->unidades_por_caja,
            'cajas_cerradas' => $d->cajas_cerradas,
            'unidades_abiertas' => $d->unidades_abiertas,
            'total_unidades' => $d->total_unidades,
            'cajas_abiertas' => $d->cajasAbiertas->map(fn ($c) => [
                'uuid' => $c->uuid, 'identificador' => $c->identificador, 'unidades' => $c->unidades_restantes,
            ])->values(),
            'actualizado' => $d->updated_at?->toIso8601String(),
        ];
    }

    /** Estado completo del conteo para el celular. */
    public function estado(Inventario $inventario, User $usuario): array
    {
        $detalles = $inventario->detalles()->with(['presentacion.medicamento', 'lote', 'cajasAbiertas'])->orderBy('id')->get();
        $ultimos = Escaneo::where('inventario_id', $inventario->id)->where('user_id', $usuario->id)
            ->whereIn('resultado', ['contado', 'manual'])->where('deshecho', false)->orderByDesc('id')->limit(20)
            ->get(['uuid', 'inventario_detalle_id', 'codigo_leido', 'cantidad', 'escaneado_en']);

        return [
            'inventario' => [
                'id' => $inventario->id, 'codigo' => $inventario->codigo, 'estado' => $inventario->estado,
                'estado_texto' => $inventario->estado_texto, 'editable' => $inventario->esEditable(),
            ],
            'detalles' => $detalles->map(fn ($d) => $this->detalleDto($d))->values(),
            'ultimos_escaneos' => $ultimos,
            'servidor' => now()->toIso8601String(),
        ];
    }

    /**
     * Comparación físico vs. registrado (Módulo 8). Si el inventario sigue en proceso se compara
     * contra el stock oficial actual (vista previa); si no, contra la foto guardada al finalizar.
     */
    public function comparacion(Inventario $inventario): array
    {
        $detalles = $inventario->detalles()->with(['presentacion.medicamento', 'lote', 'ajuste'])->get();
        $filas = $detalles->map(function (InventarioDetalle $d) {
            $registrado = $d->stock_registrado ?? ($d->lote?->stock_registrado ?? 0);
            $dif = self::calcularDiferencia($d->total_unidades, $registrado);
            $d->setAttribute('stock_comparado', $registrado);
            $d->setAttribute('diferencia_calculada', $dif);
            $d->setAttribute('color', $dif === 0 ? 'verde' : ($dif < 0 ? 'rojo' : 'amarillo'));

            return $d;
        })->sortBy(fn ($d) => mb_strtolower($d->presentacion->medicamento->dci.' '.$d->presentacion->descripcion.' '.($d->lote?->fecha_vencimiento?->format('Ymd') ?? '99999999')))->values();

        return [
            'filas' => $filas,
            'es_preliminar' => $inventario->estado === Inventario::EN_PROCESO,
            'resumen' => [
                'renglones' => $filas->count(),
                'coincidentes' => $filas->where('color', 'verde')->count(),
                'con_faltante' => $filas->where('color', 'rojo')->count(),
                'con_sobrante' => $filas->where('color', 'amarillo')->count(),
                'unidades_faltantes' => abs($filas->where('diferencia_calculada', '<', 0)->sum('diferencia_calculada')),
                'unidades_sobrantes' => $filas->where('diferencia_calculada', '>', 0)->sum('diferencia_calculada'),
                'total_fisico' => $filas->sum('total_unidades'),
                'total_registrado' => $filas->sum('stock_comparado'),
            ],
        ];
    }
}
