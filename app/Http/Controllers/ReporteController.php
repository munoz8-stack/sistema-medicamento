<?php

namespace App\Http\Controllers;

use App\Models\Inventario;
use App\Models\Medicamento;
use App\Services\AuditoriaService;
use App\Services\ExportService;
use App\Services\ReporteService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReporteController extends Controller
{
    public function index()
    {
        return view('reportes.index', [
            'tipos' => ReporteService::TIPOS,
            'requierenInventario' => ReporteService::REQUIEREN_INVENTARIO,
            'inventarios' => Inventario::where('estado', '!=', Inventario::ANULADO)->orderByDesc('id')->limit(100)->get(),
            'medicamentos' => Medicamento::orderBy('dci')->get(),
        ]);
    }

    public function generar(Request $request, ReporteService $reportes, ExportService $export, AuditoriaService $auditoria)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(ReporteService::TIPOS))],
            'formato' => ['required', Rule::in(['ver', 'pdf', 'excel'])],
            'inventario_id' => ['nullable', 'integer', 'exists:inventarios,id'],
            'medicamento_id' => ['nullable', 'integer', 'exists:medicamentos,id'],
            'dias' => ['nullable', 'integer', 'min:1', 'max:730'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        try {
            $r = $reportes->generar($datos['tipo'], $datos);
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $usuario = $request->user()->name;
        if ($datos['formato'] !== 'ver') {
            $auditoria->registrar('reporte.generado', null, "{$r['titulo']} ({$datos['formato']})");
        }

        return match ($datos['formato']) {
            'pdf' => $export->pdf($r, $usuario),
            'excel' => $export->excel($r, $usuario),
            default => view('reportes.ver', ['r' => $r, 'query' => $request->except('formato')]),
        };
    }
}
