<?php

namespace App\Services;

use App\Models\Inventario;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\Presentacion;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Construye los datos de los 8 reportes con un formato común (título, columnas, filas)
 * que luego se exportan a PDF o Excel.
 */
class ReporteService
{
    public const TIPOS = [
        'inventario_general' => 'Inventario general',
        'inventario_medicamento' => 'Inventario por medicamento',
        'inventario_lote' => 'Inventario por lote',
        'proximos_vencer' => 'Medicamentos próximos a vencer',
        'vencidos' => 'Medicamentos vencidos',
        'stock_bajo' => 'Medicamentos con stock bajo',
        'diferencias' => 'Diferencias encontradas',
        'historial' => 'Historial de inventarios',
    ];

    /** Tipos que se basan en un inventario físico concreto. */
    public const REQUIEREN_INVENTARIO = ['inventario_general', 'inventario_medicamento', 'inventario_lote', 'diferencias'];

    private const COLUMNAS_BASE = [
        'medicamento' => 'Medicamento',
        'codigo' => 'Código de barras',
        'presentacion' => 'Presentación',
        'cajas_cerradas' => 'Cajas cerradas',
        'unidades_abiertas' => 'Unid. abiertas',
        'total_unidades' => 'Total unidades',
        'lote' => 'Lote',
        'vencimiento' => 'Vencimiento',
    ];

    public function __construct(private ConfiguracionService $config, private StockConsultaService $stock) {}

    public function generar(string $tipo, array $filtros = []): array
    {
        if (! isset(self::TIPOS[$tipo])) {
            throw new DomainException('Tipo de reporte no válido.');
        }

        $inventario = null;
        if (in_array($tipo, self::REQUIEREN_INVENTARIO, true)) {
            $inventario = ! empty($filtros['inventario_id'])
                ? Inventario::with('responsable')->find($filtros['inventario_id'])
                : Inventario::with('responsable')->where('estado', '!=', Inventario::ANULADO)->orderByDesc('id')->first();
            if (! $inventario) {
                throw new DomainException('No hay un inventario para generar este reporte.');
            }
        }

        $reporte = match ($tipo) {
            'inventario_general' => $this->general($inventario),
            'inventario_medicamento' => $this->porMedicamento($inventario, (int) ($filtros['medicamento_id'] ?? 0)),
            'inventario_lote' => $this->porLote($inventario),
            'diferencias' => $this->diferencias($inventario),
            'proximos_vencer' => $this->vencimientos(false, (int) ($filtros['dias'] ?? $this->config->int('dias_alerta_vencimiento'))),
            'vencidos' => $this->vencimientos(true),
            'stock_bajo' => $this->stockBajo(),
            'historial' => $this->historial($filtros),
        };

        return $reporte + [
            'tipo' => $tipo,
            'titulo' => self::TIPOS[$tipo],
            'establecimiento' => $this->config->get('nombre_establecimiento'),
            'area' => $this->config->get('area'),
            'fecha' => now(),
            'inventario' => $inventario,
            'responsable' => $inventario?->responsable?->name,
            'columnas_numericas' => ['cajas_cerradas', 'unidades_abiertas', 'total_unidades', 'stock_registrado', 'diferencia', 'renglones', 'faltantes', 'sobrantes', 'stock', 'stock_minimo', 'dias'],
        ];
    }

    private function detalles(Inventario $inv): Collection
    {
        return $inv->detalles()->with(['presentacion.medicamento', 'presentacion.codigosBarras', 'lote'])->get()
            ->sortBy(fn ($d) => mb_strtolower($d->presentacion->medicamento->dci.' '.$d->presentacion->descripcion.' '.($d->lote?->numero_lote ?? '')))->values();
    }

    private function filaDetalle($d, bool $conDiferencia = false): array
    {
        $fila = [
            'medicamento' => $d->presentacion->medicamento->nombre_completo,
            'codigo' => $d->presentacion->codigosBarras->first()?->codigo ?? '—',
            'presentacion' => $d->presentacion->descripcion,
            'cajas_cerradas' => $d->cajas_cerradas,
            'unidades_abiertas' => $d->unidades_abiertas,
            'total_unidades' => $d->total_unidades,
            'lote' => $d->lote?->numero_lote ?? 'Sin lote',
            'vencimiento' => $d->lote?->fecha_vencimiento?->format('d/m/Y') ?? '—',
        ];
        if ($conDiferencia) {
            $registrado = $d->stock_registrado ?? ($d->lote?->stock_registrado ?? 0);
            $fila['stock_registrado'] = $registrado;
            $fila['diferencia'] = $d->total_unidades - $registrado;
        }

        return $fila;
    }

    private function totales(Collection $filas, array $campos): array
    {
        return collect($campos)->mapWithKeys(fn ($c) => [$c => $filas->sum($c)])->all();
    }

    /** Agrupa por medicamento y presentación; los lotes se listan sin mezclar sus cantidades. */
    private function general(Inventario $inv): array
    {
        $filas = $this->detalles($inv)->groupBy('presentacion_id')->map(function (Collection $grupo) {
            $p = $grupo->first()->presentacion;
            $lotes = $grupo->map(fn ($d) => ($d->lote?->numero_lote ?? 'Sin lote').': '.number_format($d->total_unidades))->implode('; ');
            $venc = $grupo->pluck('lote.fecha_vencimiento')->filter()->min();

            return [
                'medicamento' => $p->medicamento->nombre_completo,
                'codigo' => $p->codigosBarras->first()?->codigo ?? '—',
                'presentacion' => $p->descripcion,
                'cajas_cerradas' => $grupo->sum('cajas_cerradas'),
                'unidades_abiertas' => $grupo->sum('unidades_abiertas'),
                'total_unidades' => $grupo->sum('total_unidades'),
                'lote' => $lotes,
                'vencimiento' => $venc ? Carbon::parse($venc)->format('d/m/Y').' (más próximo)' : '—',
            ];
        })->values();

        return ['subtitulo' => "Inventario {$inv->codigo} — {$inv->estado_texto}", 'columnas' => self::COLUMNAS_BASE, 'filas' => $filas,
            'totales' => $this->totales($filas, ['cajas_cerradas', 'unidades_abiertas', 'total_unidades'])];
    }

    private function porMedicamento(Inventario $inv, int $medicamentoId): array
    {
        $med = Medicamento::find($medicamentoId);
        if (! $med) {
            throw new DomainException('Seleccione el medicamento para el reporte.');
        }
        $filas = $this->detalles($inv)->filter(fn ($d) => $d->presentacion->medicamento_id === $med->id)
            ->map(fn ($d) => $this->filaDetalle($d, true))->values();

        return ['subtitulo' => "Inventario {$inv->codigo} — {$med->nombre_completo}",
            'columnas' => self::COLUMNAS_BASE + ['stock_registrado' => 'Stock registrado', 'diferencia' => 'Diferencia'],
            'filas' => $filas, 'totales' => $this->totales($filas, ['cajas_cerradas', 'unidades_abiertas', 'total_unidades', 'stock_registrado', 'diferencia'])];
    }

    private function porLote(Inventario $inv): array
    {
        $filas = $this->detalles($inv)->map(fn ($d) => $this->filaDetalle($d, true))->values();

        return ['subtitulo' => "Inventario {$inv->codigo} — detalle por lote",
            'columnas' => self::COLUMNAS_BASE + ['stock_registrado' => 'Stock registrado', 'diferencia' => 'Diferencia'],
            'filas' => $filas, 'totales' => $this->totales($filas, ['cajas_cerradas', 'unidades_abiertas', 'total_unidades', 'stock_registrado', 'diferencia'])];
    }

    private function diferencias(Inventario $inv): array
    {
        $filas = $this->detalles($inv)->map(fn ($d) => $this->filaDetalle($d, true))->filter(fn ($f) => $f['diferencia'] !== 0)->values()
            ->map(fn ($f) => $f + ['situacion' => $f['diferencia'] < 0 ? 'Faltante' : 'Sobrante']);

        return ['subtitulo' => "Inventario {$inv->codigo} — diferencia = stock físico − stock registrado",
            'columnas' => self::COLUMNAS_BASE + ['stock_registrado' => 'Stock registrado', 'diferencia' => 'Diferencia', 'situacion' => 'Situación'],
            'filas' => $filas, 'totales' => $this->totales($filas, ['total_unidades', 'stock_registrado', 'diferencia'])];
    }

    /** Basado en el stock oficial de cada lote, expresado en cajas completas + unidades sueltas. */
    private function vencimientos(bool $vencidos, int $dias = 0): array
    {
        $q = Lote::with(['presentacion.medicamento', 'presentacion.codigosBarras'])->where('stock_registrado', '>', 0)->orderBy('fecha_vencimiento');
        $vencidos ? $q->vencidos() : $q->proximosAVencer($dias);

        $filas = $q->get()->map(function (Lote $l) {
            [$cajas, $sueltas] = $l->equivalenteCajas();

            return [
                'medicamento' => $l->presentacion->medicamento->nombre_completo,
                'codigo' => $l->presentacion->codigosBarras->first()?->codigo ?? '—',
                'presentacion' => $l->presentacion->descripcion,
                'cajas_cerradas' => $cajas,
                'unidades_abiertas' => $sueltas,
                'total_unidades' => $l->stock_registrado,
                'lote' => $l->numero_lote,
                'vencimiento' => $l->fecha_vencimiento->format('d/m/Y'),
                'dias' => $l->diasParaVencer(),
            ];
        });

        return [
            'subtitulo' => ($vencidos ? 'Lotes vencidos con existencias' : "Lotes que vencen en los próximos {$dias} días").' — según stock registrado (cajas equivalentes)',
            'columnas' => self::COLUMNAS_BASE + ['dias' => $vencidos ? 'Días vencido' : 'Días restantes'],
            'filas' => $vencidos ? $filas->map(fn ($f) => array_merge($f, ['dias' => abs($f['dias'])])) : $filas,
            'totales' => $this->totales($filas, ['total_unidades']),
        ];
    }

    private function stockBajo(): array
    {
        $bajos = $this->stock->stockBajo();
        $presentaciones = Presentacion::with('codigosBarras')->whereIn('medicamento_id', $bajos->pluck('id'))->get()->groupBy('medicamento_id');
        $filas = $bajos->map(function ($m) use ($presentaciones) {
            $p = $presentaciones->get($m->id)?->first();
            $upc = max(1, (int) ($p?->unidades_por_caja ?? 1));

            return [
                'medicamento' => trim("{$m->dci} {$m->concentracion}".($m->nombre_comercial ? " ({$m->nombre_comercial})" : '')),
                'codigo' => $p?->codigosBarras->first()?->codigo ?? '—',
                'presentacion' => $p?->descripcion ?? '—',
                'cajas_cerradas' => intdiv($m->stock, $upc),
                'unidades_abiertas' => $m->stock % $upc,
                'total_unidades' => $m->stock,
                'lote' => 'Todos los vigentes',
                'vencimiento' => '—',
                'stock_minimo' => $m->stock_minimo,
            ];
        });

        return ['subtitulo' => 'Stock vigente (lotes no vencidos) por debajo del mínimo', 'columnas' => self::COLUMNAS_BASE + ['stock_minimo' => 'Stock mínimo'],
            'filas' => $filas, 'totales' => []];
    }

    private function historial(array $filtros): array
    {
        $q = Inventario::with('responsable', 'revisor')->withCount('detalles')
            ->withSum('detalles as total', 'total_unidades')
            ->orderByDesc('fecha_inicio');
        if (! empty($filtros['desde'])) {
            $q->whereDate('fecha_inicio', '>=', $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $q->whereDate('fecha_inicio', '<=', $filtros['hasta']);
        }
        $filas = $q->get()->map(function (Inventario $i) {
            $dif = $i->detalles()->selectRaw('COALESCE(SUM(-diferencia) FILTER (WHERE diferencia < 0),0)::int f, COALESCE(SUM(diferencia) FILTER (WHERE diferencia > 0),0)::int s')->first();

            return [
                'codigo' => $i->codigo,
                'inicio' => $i->fecha_inicio->format('d/m/Y H:i'),
                'fin' => $i->fecha_fin?->format('d/m/Y H:i') ?? '—',
                'responsable' => $i->responsable->name,
                'estado' => $i->estado_texto,
                'revisor' => $i->revisor?->name ?? '—',
                'renglones' => $i->detalles_count,
                'total_unidades' => (int) $i->total,
                'faltantes' => $dif->f,
                'sobrantes' => $dif->s,
            ];
        });

        return ['subtitulo' => 'Inventarios registrados', 'columnas' => [
            'codigo' => 'Código', 'inicio' => 'Inicio', 'fin' => 'Fin', 'responsable' => 'Responsable', 'estado' => 'Estado',
            'revisor' => 'Revisado por', 'renglones' => 'Renglones', 'total_unidades' => 'Total unidades', 'faltantes' => 'Unid. faltantes', 'sobrantes' => 'Unid. sobrantes',
        ], 'filas' => $filas, 'totales' => []];
    }
}
