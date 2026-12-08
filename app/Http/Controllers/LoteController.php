<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoteRequest;
use App\Http\Requests\MovimientoRequest;
use App\Models\Lote;
use App\Models\Presentacion;
use App\Services\AuditoriaService;
use App\Services\ConfiguracionService;
use App\Services\InventarioService;
use App\Services\StockService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LoteController extends Controller
{
    public function __construct(private AuditoriaService $auditoria, private ConfiguracionService $cfg) {}

    public function index(Request $request)
    {
        $dias = $this->cfg->int('dias_alerta_vencimiento');
        $filtro = $request->query('vigencia', 'todos');
        $q = $request->query('q');

        $lotes = Lote::with('presentacion.medicamento')
            ->join('presentaciones', 'presentaciones.id', '=', 'lotes.presentacion_id')
            ->join('medicamentos', 'medicamentos.id', '=', 'presentaciones.medicamento_id')
            ->select('lotes.*')
            ->when($q, function ($x) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $x->where(fn ($w) => $w->where('lotes.numero_lote', 'ilike', $like)->orWhere('medicamentos.dci', 'ilike', $like)->orWhere('medicamentos.nombre_comercial', 'ilike', $like));
            })
            ->when($filtro === 'vencidos', fn ($x) => $x->whereDate('lotes.fecha_vencimiento', '<', Carbon::today()))
            ->when($filtro === 'por_vencer', fn ($x) => $x->whereDate('lotes.fecha_vencimiento', '>=', Carbon::today())->whereDate('lotes.fecha_vencimiento', '<=', Carbon::today()->addDays($dias)))
            ->when($filtro === 'vigentes', fn ($x) => $x->whereDate('lotes.fecha_vencimiento', '>', Carbon::today()->addDays($dias)))
            ->when($request->boolean('con_stock'), fn ($x) => $x->where('lotes.stock_registrado', '>', 0))
            ->orderBy('lotes.fecha_vencimiento')
            ->paginate(25)->withQueryString();

        $conteo = [
            'vencidos' => Lote::vencidos()->where('stock_registrado', '>', 0)->count(),
            'por_vencer' => Lote::proximosAVencer($dias)->where('stock_registrado', '>', 0)->count(),
        ];

        return view('lotes.index', compact('lotes', 'filtro', 'q', 'dias', 'conteo'));
    }

    public function create(Request $request)
    {
        return view('lotes.form', [
            'lote' => new Lote(['estado' => 'activo']),
            'presentaciones' => $this->presentaciones(),
            'presentacionId' => $request->query('presentacion_id'),
        ]);
    }

    public function store(LoteRequest $request, StockService $stock)
    {
        $lote = $this->crearLote($request, $stock);
        if ($request->expectsJson()) {
            return response()->json(['lote' => app(InventarioService::class)->loteDto($lote), 'mensaje' => 'Lote registrado.'], 201);
        }

        return redirect()->route('lotes.show', $lote)->with('ok', 'Lote registrado.');
    }

    private function crearLote(LoteRequest $request, StockService $stock): Lote
    {
        return DB::transaction(function () use ($request, $stock) {
            $lote = Lote::create($request->safe()->only(['presentacion_id', 'numero_lote', 'fecha_fabricacion', 'fecha_vencimiento'])
                + ['estado' => 'activo', 'stock_registrado' => 0, 'created_by' => $request->user()->id]);
            $this->auditoria->registrar('lote.creado', $lote, "Lote {$lote->numero_lote}");

            $inicial = (int) $request->input('stock_inicial', 0);
            if ($inicial > 0 && $request->user()->tienePermiso('lotes.gestionar')) {
                $stock->registrarMovimiento($lote, 'inicial', $inicial, $request->user(), $request->input('documento'), 'Stock inicial del lote');
            }

            return $lote->fresh('presentacion.medicamento');
        });
    }

    public function show(Lote $lote)
    {
        $lote->load(['presentacion.medicamento', 'movimientos.usuario']);

        return view('lotes.show', ['lote' => $lote, 'dias' => $this->cfg->int('dias_alerta_vencimiento')]);
    }

    public function edit(Lote $lote)
    {
        return view('lotes.form', ['lote' => $lote->load('presentacion.medicamento'), 'presentaciones' => collect(), 'presentacionId' => $lote->presentacion_id]);
    }

    public function update(LoteRequest $request, Lote $lote)
    {
        $antes = $lote->toArray();
        $lote->update($request->safe()->only(['numero_lote', 'fecha_fabricacion', 'fecha_vencimiento', 'estado']));
        $this->auditoria->registrar('lote.editado', $lote, "Lote {$lote->numero_lote}", $antes, $lote->fresh()->toArray());

        return redirect()->route('lotes.show', $lote)->with('ok', 'Lote actualizado.');
    }

    public function movimiento(MovimientoRequest $request, Lote $lote, StockService $stock)
    {
        $cantidad = (int) $request->cantidad * ($request->tipo === 'salida' ? -1 : 1);
        try {
            $stock->registrarMovimiento($lote, $request->tipo, $cantidad, $request->user(), $request->documento, $request->motivo);
        } catch (DomainException $e) {
            return back()->withErrors(['cantidad' => $e->getMessage()])->withInput();
        }

        return back()->with('ok', 'Movimiento registrado.');
    }

    private function presentaciones()
    {
        return Presentacion::with('medicamento')->where('activo', true)
            ->whereHas('medicamento', fn ($m) => $m->where('activo', true))
            ->get()->sortBy(fn ($p) => $p->medicamento->dci.' '.$p->descripcion)->values();
    }
}
