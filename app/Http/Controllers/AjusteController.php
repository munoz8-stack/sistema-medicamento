<?php

namespace App\Http\Controllers;

use App\Models\AjusteStock;
use App\Services\StockService;
use DomainException;
use Illuminate\Http\Request;

class AjusteController extends Controller
{
    public function index(Request $request)
    {
        $estado = $request->query('estado', 'pendiente');
        $ajustes = AjusteStock::with(['inventario', 'lote.presentacion.medicamento', 'solicitante', 'resolutor'])
            ->when($estado !== 'todos', fn ($q) => $q->where('estado', $estado))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('ajustes.index', compact('ajustes', 'estado'));
    }

    public function aplicar(Request $request, AjusteStock $ajuste, StockService $stock)
    {
        $request->validate(['motivo' => ['nullable', 'string', 'max:500']]);
        try {
            $stock->aplicarAjuste($ajuste, $request->user(), $request->motivo);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Ajuste autorizado y aplicado al stock oficial.');
    }

    public function rechazar(Request $request, AjusteStock $ajuste, StockService $stock)
    {
        $request->validate(['motivo' => ['required', 'string', 'max:500']]);
        try {
            $stock->rechazarAjuste($ajuste, $request->user(), $request->motivo);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('ok', 'Ajuste rechazado. El stock oficial no se modificó.');
    }
}
