<?php

namespace App\Services;

use App\Models\Inventario;
use App\Models\Lote;
use App\Models\Medicamento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Indicadores del dashboard calculados con datos reales de la base de datos.
 */
class DashboardService
{
    public function __construct(private ConfiguracionService $config, private StockConsultaService $stock) {}

    public function indicadores(): array
    {
        $dias = $this->config->int('dias_alerta_vencimiento');
        $stock = $this->stock->stockPorMedicamento();

        return [
            'medicamentos' => Medicamento::activos()->count(),
            'inventarios' => Inventario::whereIn('estado', [Inventario::PENDIENTE, Inventario::APROBADO, Inventario::OBSERVADO])->count(),
            'pendientes' => Inventario::where('estado', Inventario::PENDIENTE)->count(),
            'en_proceso' => Inventario::where('estado', Inventario::EN_PROCESO)->count(),
            'stock_bajo' => $stock->filter(fn ($m) => $m->stock_minimo > 0 && $m->stock < $m->stock_minimo)->count(),
            'por_vencer' => Lote::proximosAVencer($dias)->where('stock_registrado', '>', 0)->count(),
            'vencidos' => Lote::vencidos()->where('stock_registrado', '>', 0)->count(),
            'dias_alerta' => $dias,
        ];
    }

    public function graficos(): array
    {
        // Inventarios por mes (últimos 12 meses)
        $desde = Carbon::now()->startOfMonth()->subMonths(11);
        $porMes = Inventario::where('estado', '!=', Inventario::ANULADO)->where('fecha_inicio', '>=', $desde)
            ->selectRaw("to_char(fecha_inicio, 'YYYY-MM') AS mes, COUNT(*) AS total")->groupBy('mes')->pluck('total', 'mes');
        $meses = [];
        $valores = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $desde->copy()->addMonths($i);
            $meses[] = ucfirst($m->locale('es')->isoFormat('MMM YY'));
            $valores[] = (int) ($porMes[$m->format('Y-m')] ?? 0);
        }

        $stock = $this->stock->stockPorMedicamento();
        $etiqueta = fn ($m) => mb_strimwidth($m->dci.' '.$m->concentracion, 0, 28, '…');
        $mayores = $stock->sortByDesc('stock')->take(5)->values();
        $menores = $stock->sortBy('stock')->take(5)->values();

        $diferencias = DB::table('inventarios as i')
            ->join('inventario_detalles as d', 'd.inventario_id', '=', 'i.id')
            ->whereIn('i.estado', [Inventario::PENDIENTE, Inventario::APROBADO, Inventario::OBSERVADO])
            ->groupBy('i.id', 'i.codigo')
            ->orderByDesc('i.id')->limit(8)
            ->selectRaw('i.codigo, COALESCE(SUM(-d.diferencia) FILTER (WHERE d.diferencia < 0),0)::int AS faltantes, COALESCE(SUM(d.diferencia) FILTER (WHERE d.diferencia > 0),0)::int AS sobrantes')
            ->get()->reverse()->values();

        return [
            'por_mes' => ['labels' => $meses, 'data' => $valores],
            'mayores' => ['labels' => $mayores->map($etiqueta), 'data' => $mayores->pluck('stock')],
            'menores' => ['labels' => $menores->map($etiqueta), 'data' => $menores->pluck('stock')],
            'diferencias' => ['labels' => $diferencias->pluck('codigo'), 'faltantes' => $diferencias->pluck('faltantes'), 'sobrantes' => $diferencias->pluck('sobrantes')],
        ];
    }

    public function alertasVencimiento(int $limite = 6)
    {
        return Lote::with('presentacion.medicamento')->where('stock_registrado', '>', 0)
            ->whereDate('fecha_vencimiento', '<=', Carbon::today()->addDays($this->config->int('dias_alerta_vencimiento')))
            ->orderBy('fecha_vencimiento')->limit($limite)->get();
    }
}
