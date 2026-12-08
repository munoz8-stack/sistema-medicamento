<?php

namespace App\Http\Controllers;

use App\Http\Requests\MedicamentoRequest;
use App\Models\Laboratorio;
use App\Models\Medicamento;
use App\Services\AuditoriaService;
use App\Services\BarcodeService;
use App\Services\ConfiguracionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MedicamentoController extends Controller
{
    public function __construct(private AuditoriaService $auditoria) {}

    public function index(Request $request, BarcodeService $barcodes)
    {
        $q = $request->query('q');
        $estado = $request->query('estado', 'activos');

        // Búsqueda exacta por código de barras: ir directo a la ficha
        if ($q && ($cb = $barcodes->buscar($q))) {
            return redirect()->route('medicamentos.show', $cb->presentacion->medicamento_id);
        }

        $medicamentos = Medicamento::with(['laboratorio', 'presentaciones.codigosBarras'])
            ->buscar($q)
            ->when($estado === 'activos', fn ($x) => $x->where('activo', true))
            ->when($estado === 'inactivos', fn ($x) => $x->where('activo', false))
            ->orderBy('dci')->orderBy('concentracion')
            ->paginate(20)->withQueryString();

        return view('medicamentos.index', compact('medicamentos', 'q', 'estado'));
    }

    public function create(Request $request)
    {
        return view('medicamentos.form', [
            'medicamento' => new Medicamento(['activo' => true, 'stock_minimo' => 0]),
            'codigo' => $request->query('codigo'),
            'laboratorios' => Laboratorio::orderBy('nombre')->pluck('nombre'),
            'volver' => $request->query('volver'),
        ]);
    }

    public function store(MedicamentoRequest $request)
    {
        $medicamento = DB::transaction(function () use ($request) {
            $medicamento = Medicamento::create($this->datos($request) + ['created_by' => $request->user()->id, 'activo' => true]);
            $presentacion = $medicamento->presentaciones()->create([
                'descripcion' => $request->presentacion,
                'unidades_por_caja' => $request->unidades_por_caja,
            ]);
            if ($request->filled('codigo_barras')) {
                $codigo = preg_replace('/\s+/', '', $request->codigo_barras);
                $presentacion->codigosBarras()->create(['codigo' => $codigo, 'tipo' => app(BarcodeService::class)->validar($codigo, 'CODE_128')['tipo']]);
            }
            $this->auditoria->registrar('medicamento.creado', $medicamento, $medicamento->nombre_completo, null, $medicamento->toArray());

            return $medicamento;
        });

        $volver = $request->input('volver');
        if ($volver && $this->esUrlInterna($volver)) {
            return redirect($volver)->with('ok', 'Medicamento registrado. Ya puede escanearlo.');
        }

        return redirect()->route('medicamentos.show', $medicamento)->with('ok', 'Medicamento registrado correctamente.');
    }

    public function show(Medicamento $medicamento, ConfiguracionService $cfg)
    {
        $medicamento->load(['laboratorio', 'presentaciones.codigosBarras', 'presentaciones.lotes' => fn ($q) => $q->orderBy('fecha_vencimiento')]);

        return view('medicamentos.show', ['medicamento' => $medicamento, 'diasAlerta' => $cfg->int('dias_alerta_vencimiento')]);
    }

    public function edit(Medicamento $medicamento)
    {
        return view('medicamentos.form', [
            'medicamento' => $medicamento,
            'codigo' => null,
            'laboratorios' => Laboratorio::orderBy('nombre')->pluck('nombre'),
            'volver' => null,
        ]);
    }

    public function update(MedicamentoRequest $request, Medicamento $medicamento)
    {
        $antes = $medicamento->toArray();
        $medicamento->update($this->datos($request) + ['updated_by' => $request->user()->id, 'activo' => $request->boolean('activo')]);
        $this->auditoria->registrar('medicamento.editado', $medicamento, $medicamento->nombre_completo, $antes, $medicamento->fresh()->toArray());

        return redirect()->route('medicamentos.show', $medicamento)->with('ok', 'Medicamento actualizado.');
    }

    /** Elimina solo si no tiene historial; en caso contrario se desactiva. */
    public function destroy(Medicamento $medicamento)
    {
        if ($medicamento->tieneHistorial()) {
            $medicamento->update(['activo' => false]);
            $this->auditoria->registrar('medicamento.desactivado', $medicamento, $medicamento->nombre_completo);

            return redirect()->route('medicamentos.index')->with('ok', 'El medicamento tiene historial: se desactivó en lugar de eliminarse.');
        }

        DB::transaction(function () use ($medicamento) {
            $this->auditoria->registrar('medicamento.eliminado', $medicamento, $medicamento->nombre_completo, $medicamento->toArray());
            foreach ($medicamento->presentaciones as $p) {
                $p->codigosBarras()->delete();
                $p->delete();
            }
            $medicamento->delete();
        });

        return redirect()->route('medicamentos.index')->with('ok', 'Medicamento eliminado.');
    }

    public function alternarEstado(Medicamento $medicamento)
    {
        $medicamento->update(['activo' => ! $medicamento->activo]);
        $this->auditoria->registrar($medicamento->activo ? 'medicamento.activado' : 'medicamento.desactivado', $medicamento, $medicamento->nombre_completo);

        return back()->with('ok', $medicamento->activo ? 'Medicamento activado.' : 'Medicamento desactivado (su historial se conserva).');
    }

    /** Evita redirecciones abiertas: mismo esquema, host y puerto que la aplicación, sin credenciales. */
    private function esUrlInterna(string $url): bool
    {
        $destino = parse_url($url);
        $propia = parse_url(url('/'));
        if ($destino === false || isset($destino['user']) || isset($destino['pass'])) {
            return false;
        }

        return ($destino['scheme'] ?? null) === ($propia['scheme'] ?? null)
            && strcasecmp($destino['host'] ?? '', $propia['host'] ?? '') === 0
            && ($destino['port'] ?? null) === ($propia['port'] ?? null);
    }

    private function datos(MedicamentoRequest $request): array
    {
        $lab = trim((string) $request->laboratorio);

        return $request->safe()->only(['dci', 'nombre_comercial', 'concentracion', 'forma_farmaceutica', 'unidad_medida', 'descripcion', 'stock_minimo'])
            + ['laboratorio_id' => $lab !== '' ? Laboratorio::firstOrCreate(['nombre' => $lab])->id : null];
    }
}
