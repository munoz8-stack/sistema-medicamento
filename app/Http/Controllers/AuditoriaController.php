<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $registros = Auditoria::with('usuario')
            ->when($request->query('accion'), fn ($q, $a) => $q->where('accion', 'like', $a.'%'))
            ->when($request->query('desde'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('hasta'), fn ($q, $h) => $q->whereDate('created_at', '<=', $h))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('auditoria.index', compact('registros'));
    }
}
