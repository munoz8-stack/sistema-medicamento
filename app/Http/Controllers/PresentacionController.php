<?php

namespace App\Http\Controllers;

use App\Http\Requests\PresentacionRequest;
use App\Models\CodigoBarras;
use App\Models\InventarioDetalle;
use App\Models\Medicamento;
use App\Models\Presentacion;
use App\Services\AuditoriaService;
use App\Services\BarcodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PresentacionController extends Controller
{
    public function __construct(private AuditoriaService $auditoria, private BarcodeService $barcodes) {}

    public function store(PresentacionRequest $request, Medicamento $medicamento)
    {
        DB::transaction(function () use ($request, $medicamento) {
            $p = $medicamento->presentaciones()->create($request->safe()->only(['descripcion', 'unidades_por_caja']));
            if ($request->filled('codigo_barras')) {
                $this->crearCodigo($p, $request->codigo_barras);
            }
            $this->auditoria->registrar('presentacion.creada', $p, $p->descripcion);
        });

        return back()->with('ok', 'Presentación agregada.');
    }

    public function update(PresentacionRequest $request, Presentacion $presentacion)
    {
        $usada = InventarioDetalle::where('presentacion_id', $presentacion->id)->exists() || $presentacion->lotes()->exists();
        if ($usada && (int) $request->unidades_por_caja !== $presentacion->unidades_por_caja) {
            return back()->withErrors(['unidades_por_caja' => 'No se puede cambiar las unidades por caja de una presentación con lotes o inventarios. Cree una nueva presentación.']);
        }
        $antes = $presentacion->toArray();
        $presentacion->update($request->safe()->only(['descripcion', 'unidades_por_caja']) + ['activo' => $request->boolean('activo', true)]);
        if ($request->filled('codigo_barras')) {
            $this->crearCodigo($presentacion, $request->codigo_barras);
        }
        $this->auditoria->registrar('presentacion.editada', $presentacion, $presentacion->descripcion, $antes, $presentacion->toArray());

        return back()->with('ok', 'Presentación actualizada.');
    }

    public function agregarCodigo(Request $request, Presentacion $presentacion)
    {
        $request->validate(['codigo' => ['required', 'string', 'max:48', 'unique:codigos_barras,codigo']],
            ['codigo.unique' => 'Este código de barras ya está registrado para otro producto.']);
        $r = $this->barcodes->validar($request->codigo, ctype_digit($request->codigo) ? null : 'CODE_128');
        if (! $r['valido']) {
            return back()->withErrors(['codigo' => $r['mensaje']]);
        }
        $this->crearCodigo($presentacion, $request->codigo);

        return back()->with('ok', 'Código de barras agregado.');
    }

    public function eliminarCodigo(CodigoBarras $codigo)
    {
        $this->auditoria->registrar('codigo_barras.eliminado', $codigo, $codigo->codigo, $codigo->toArray());
        $codigo->delete();

        return back()->with('ok', 'Código de barras eliminado.');
    }

    private function crearCodigo(Presentacion $p, string $codigo): void
    {
        $codigo = $this->barcodes->normalizar($codigo);
        $cb = $p->codigosBarras()->create([
            'codigo' => $codigo,
            'tipo' => $this->barcodes->validar($codigo, 'CODE_128')['tipo'] ?? 'OTRO',
            'principal' => ! $p->codigosBarras()->exists(),
        ]);
        $this->auditoria->registrar('codigo_barras.creado', $cb, $codigo);
    }
}
