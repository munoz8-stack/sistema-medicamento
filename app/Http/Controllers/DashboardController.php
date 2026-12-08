<?php

namespace App\Http\Controllers;

use App\Models\Inventario;
use App\Services\DashboardService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard)
    {
        return view('dashboard', [
            'ind' => $dashboard->indicadores(),
            'graficos' => $dashboard->graficos(),
            'alertas' => $dashboard->alertasVencimiento(),
            'enCurso' => Inventario::where('estado', Inventario::EN_PROCESO)->with('responsable')->orderByDesc('id')->limit(3)->get(),
        ]);
    }
}
