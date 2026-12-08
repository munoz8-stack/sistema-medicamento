<?php

namespace App\Http\Controllers;

use App\Models\Inventario;
use App\Models\Presentacion;
use App\Services\BarcodeService;
use App\Services\ConfiguracionService;
use App\Services\InventarioService;
use Illuminate\Http\Request;

class EscanerController extends Controller
{
    /**
     * Acceso directo "Escanear": abre el inventario en proceso del usuario; si no hay,
     * muestra el escáner en modo consulta (identifica sin contar).
     */
    public function index(Request $request, ConfiguracionService $cfg)
    {
        $user = $request->user();
        if ($user->tienePermiso('inventarios.realizar') && ! $request->boolean('consulta')) {
            $propio = Inventario::where('estado', Inventario::EN_PROCESO)->where('responsable_id', $user->id)->latest('id')->first();
            if ($propio) {
                return redirect()->route('inventarios.escanear', $propio);
            }
        }

        return view('escaner.consulta', [
            'enCurso' => Inventario::where('estado', Inventario::EN_PROCESO)->with('responsable')->latest('id')->get(),
            'config' => ['pausa' => $cfg->int('escaneo_pausa_ms'), 'sonido' => $cfg->get('escaneo_sonido') === '1', 'vibracion' => $cfg->get('escaneo_vibracion') === '1'],
        ]);
    }

    /** Identifica un código sin contabilizarlo. */
    public function consultar(Request $request, BarcodeService $barcodes, InventarioService $inv)
    {
        $request->validate(['codigo' => ['required', 'string', 'max:64'], 'formato' => ['nullable', 'string', 'max:20']]);
        $val = $barcodes->validar($request->codigo, $request->formato);
        if (! $val['valido']) {
            return response()->json(['resultado' => 'invalido', 'codigo' => $val['codigo'], 'mensaje' => $val['mensaje']]);
        }
        $cb = $barcodes->buscar($val['codigo']);
        if (! $cb) {
            return response()->json([
                'resultado' => 'desconocido', 'codigo' => $val['codigo'],
                'mensaje' => "El código {$val['codigo']} no está registrado en el catálogo.",
                'puede_registrar' => $request->user()->tienePermiso('medicamentos.gestionar'),
            ]);
        }
        $p = $cb->presentacion;

        return response()->json([
            'resultado' => 'encontrado', 'codigo' => $val['codigo'],
            'producto' => $inv->productoDto($p, $val['codigo']) + ['url' => route('medicamentos.show', $p->medicamento_id)],
            'lotes' => $p->lotes()->orderBy('fecha_vencimiento')->get()->map(fn ($l) => $inv->loteDto($l) + ['stock' => $l->stock_registrado]),
        ]);
    }

    /**
     * Catálogo compacto para trabajar sin conexión: códigos → presentación → lotes vigentes.
     */
    public function catalogo(InventarioService $inv)
    {
        $presentaciones = Presentacion::with(['medicamento', 'codigosBarras', 'lotesVigentes'])
            ->whereHas('medicamento')->get();

        $codigos = [];
        $datos = [];
        foreach ($presentaciones as $p) {
            $datos[$p->id] = $inv->productoDto($p) + [
                'activo' => $p->activo && $p->medicamento->activo,
                'lotes' => $p->lotesVigentes->map(fn ($l) => $inv->loteDto($l))->values(),
            ];
            foreach ($p->codigosBarras as $cb) {
                $codigos[$cb->codigo] = $p->id;
            }
        }

        return response()->json(['generado' => now()->toIso8601String(), 'codigos' => $codigos, 'presentaciones' => $datos]);
    }
}
