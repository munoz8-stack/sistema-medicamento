<?php

namespace App\Http\Controllers;

use App\Models\Escaneo;
use App\Models\Inventario;
use App\Models\Medicamento;
use App\Models\OperacionSync;
use App\Models\Presentacion;
use App\Services\AuditoriaService;
use App\Services\ConfiguracionService;
use App\Services\InventarioService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    public function __construct(private InventarioService $servicio) {}

    /** "Inventario": trabajos activos. "Historial": todos, con filtros. */
    public function index(Request $request)
    {
        $historial = $request->routeIs('historial');
        $user = $request->user();
        $estado = $request->query('estado');

        $inventarios = Inventario::with(['responsable', 'revisor'])->withCount('detalles')->withSum('detalles as total', 'total_unidades')
            ->when(! $user->tienePermiso('inventarios.ver_todos'), fn ($q) => $q->where(fn ($w) => $w->where('responsable_id', $user->id)
                ->orWhereIn('id', Escaneo::where('user_id', $user->id)->select('inventario_id'))))
            ->when(! $historial, fn ($q) => $q->whereIn('estado', [Inventario::EN_PROCESO, Inventario::PENDIENTE, Inventario::OBSERVADO]))
            ->when($historial && $estado, fn ($q) => $q->where('estado', $estado))
            ->when($request->query('desde'), fn ($q, $d) => $q->whereDate('fecha_inicio', '>=', $d))
            ->when($request->query('hasta'), fn ($q, $h) => $q->whereDate('fecha_inicio', '<=', $h))
            ->orderByDesc('fecha_inicio')
            ->paginate(15)->withQueryString();

        return view('inventarios.index', compact('inventarios', 'historial', 'estado'));
    }

    public function create()
    {
        $this->authorize('create', Inventario::class);

        return view('inventarios.create', [
            'medicamentos' => Medicamento::activos()->orderBy('dci')->orderBy('concentracion')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Inventario::class);
        $datos = $request->validate([
            'alcance' => ['required', Rule::in(['general', 'parcial'])],
            'medicamentos' => ['required_if:alcance,parcial', 'array'],
            'medicamentos.*' => ['integer', 'exists:medicamentos,id'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ], ['medicamentos.required_if' => 'Seleccione los medicamentos que se contabilizarán.']);

        try {
            $inv = $this->servicio->crear($request->user(), $datos['alcance'], $datos['medicamentos'] ?? [], $datos['observaciones'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['medicamentos' => $e->getMessage()])->withInput();
        }

        return redirect()->route('inventarios.escanear', $inv)->with('ok', "Inventario {$inv->codigo} creado. Ya puede escanear las cajas cerradas.");
    }

    public function show(Inventario $inventario)
    {
        $this->authorize('view', $inventario);
        $inventario->load(['responsable', 'revisor', 'medicamentos', 'ajustes']);
        $comparacion = $this->servicio->comparacion($inventario);
        $conflictos = OperacionSync::where('inventario_id', $inventario->id)->whereIn('estado', ['conflicto', 'rechazada'])->latest()->limit(20)->get();

        return view('inventarios.show', compact('inventario', 'comparacion', 'conflictos'));
    }

    public function comparacion(Inventario $inventario)
    {
        $this->authorize('view', $inventario);

        return view('inventarios.comparacion', ['inventario' => $inventario, 'comparacion' => $this->servicio->comparacion($inventario)]);
    }

    /** Pantalla de escaneo (cajas cerradas) y registro de cajas abiertas. */
    public function escanear(Inventario $inventario, ConfiguracionService $cfg)
    {
        $this->authorize('view', $inventario);
        if (! $inventario->esEditable()) {
            return redirect()->route('inventarios.show', $inventario)->with('error', 'El inventario ya no está en proceso; no se puede seguir contando.');
        }
        $this->authorize('operar', $inventario);

        return view('inventarios.escanear', [
            'inventario' => $inventario,
            'config' => [
                'pausa' => $cfg->int('escaneo_pausa_ms'),
                'sonido' => $cfg->get('escaneo_sonido') === '1',
                'vibracion' => $cfg->get('escaneo_vibracion') === '1',
            ],
            'presentaciones' => Presentacion::with('medicamento')->where('activo', true)->get()
                ->sortBy(fn ($p) => $p->medicamento->dci.' '.$p->descripcion)->values(),
        ]);
    }

    public function cajasAbiertas(Inventario $inventario)
    {
        return redirect()->route('inventarios.escanear', [$inventario, 'tab' => 'abiertas']);
    }

    /** Estado del conteo (JSON) para el celular. */
    public function estado(Request $request, Inventario $inventario)
    {
        $this->authorize('view', $inventario);

        return response()->json($this->servicio->estado($inventario, $request->user()));
    }

    /**
     * Recibe operaciones del celular (una o un lote acumulado sin conexión) y las aplica en orden.
     * Cada operación es idempotente por uuid.
     */
    public function sync(Request $request, Inventario $inventario)
    {
        $this->authorize('view', $inventario);
        $request->validate([
            'operaciones' => ['required', 'array', 'min:1', 'max:500'],
            'operaciones.*.uuid' => ['required', 'uuid'],
            'operaciones.*.tipo' => ['required', 'string', 'max:30'],
            'operaciones.*.datos' => ['nullable', 'array'],
        ]);

        abort_unless($request->user()->tienePermiso('inventarios.realizar'), 403, 'No tiene permiso para realizar inventarios.');

        // El servicio rechaza como "conflicto" cualquier operación si el inventario ya no está en proceso.
        $resultados = [];
        foreach ($request->input('operaciones') as $op) {
            $resultados[] = $this->servicio->procesarOperacion($inventario, $request->user(), $op);
        }

        return response()->json([
            'resultados' => $resultados,
            'estado' => $this->servicio->estado($inventario->fresh(), $request->user()),
        ]);
    }

    public function finalizar(Request $request, Inventario $inventario)
    {
        $this->authorize('finalizar', $inventario);
        $request->validate(['pendientes' => ['nullable', 'integer', 'min:0'], 'observaciones' => ['nullable', 'string', 'max:1000']]);
        try {
            $this->servicio->finalizar($inventario, $request->user(), (int) $request->input('pendientes', 0), $request->observaciones);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('inventarios.show', $inventario)->with('ok', 'Conteo finalizado y enviado a revisión.');
    }

    public function aprobar(Request $request, Inventario $inventario)
    {
        $this->authorize('revisar', $inventario);
        $request->validate(['observacion' => ['nullable', 'string', 'max:1000']]);

        return $this->ejecutar(fn () => $this->servicio->aprobar($inventario, $request->user(), $request->observacion),
            'Inventario aprobado. Las diferencias quedaron como ajustes pendientes de autorización.');
    }

    public function observar(Request $request, Inventario $inventario)
    {
        $this->authorize('revisar', $inventario);
        $request->validate(['observacion' => ['required', 'string', 'max:1000']]);

        return $this->ejecutar(fn () => $this->servicio->observar($inventario, $request->user(), $request->observacion), 'Inventario observado y devuelto al responsable.');
    }

    public function reabrir(Request $request, Inventario $inventario)
    {
        $this->authorize('reabrir', $inventario);
        try {
            $this->servicio->reabrir($inventario, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('inventarios.escanear', $inventario)->with('ok', 'Inventario reabierto para corrección.');
    }

    public function anular(Request $request, Inventario $inventario)
    {
        $this->authorize('anular', $inventario);
        $request->validate(['motivo' => ['required', 'string', 'max:1000']]);

        return $this->ejecutar(fn () => $this->servicio->anular($inventario, $request->user(), $request->motivo), 'Inventario anulado.');
    }

    private function ejecutar(callable $accion, string $mensaje)
    {
        try {
            $accion();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', $mensaje);
    }
}
