@extends('layouts.app')
@section('titulo', 'Lote '.$lote->numero_lote)
@section('contenido')
@php [$cj, $su] = $lote->equivalenteCajas(); $med = $lote->presentacion->medicamento; @endphp
<div class="cabecera">
    <div><div class="migas"><a href="{{ route('lotes.index') }}">Lotes</a> › <a href="{{ route('medicamentos.show', $med) }}">{{ $med->dci }}</a></div>
        <h1>Lote <span class="mono">{{ $lote->numero_lote }}</span></h1></div>
    @can('lotes.gestionar')<div class="acciones"><a class="btn btn-claro" href="{{ route('lotes.edit', $lote) }}"><x-icono n="editar"/>Editar</a></div>@endcan
</div>
<div class="grid-2">
    <div class="card">
        <dl class="dl">
            <dt>Medicamento</dt><dd>{{ $med->nombre_completo }}</dd>
            <dt>Presentación</dt><dd>{{ $lote->presentacion->descripcion }}</dd>
            <dt>Unidades por presentación</dt><dd>{{ $lote->presentacion->unidades_por_caja }}</dd>
            <dt>Fabricación</dt><dd>{{ $lote->fecha_fabricacion?->format('d/m/Y') ?? 'No registrada' }}</dd>
            <dt>Vencimiento</dt><dd>{{ $lote->fecha_vencimiento->format('d/m/Y') }} @include('partials.vigencia', ['lote' => $lote, 'dias' => $dias])</dd>
            <dt>Estado</dt><dd>{{ \App\Models\Lote::ESTADOS[$lote->estado] }}</dd>
        </dl>
    </div>
    <div class="card">
        <h2>Stock registrado (oficial)</h2>
        <div class="stat" style="box-shadow:none;border:0;padding:0"><span class="valor">{{ number_format($lote->stock_registrado) }}</span><span class="etiqueta">unidades · equivale a {{ $cj }} caja(s) + {{ $su }} u.</span></div>
        @can('lotes.gestionar')
        <form method="POST" action="{{ route('lotes.movimiento', $lote) }}" style="margin-top:1rem">@csrf
            <div class="fila-form">
                <div class="campo"><label class="req">Tipo</label><select name="tipo" class="input"><option value="ingreso">Ingreso</option><option value="salida">Salida</option></select></div>
                <div class="campo"><label class="req">Cantidad (unidades)</label><input type="number" min="1" name="cantidad" class="input" required inputmode="numeric"></div>
                <div class="campo"><label>Documento</label><input name="documento" class="input" maxlength="80"></div>
                <div class="campo"><label>Motivo</label><input name="motivo" class="input" maxlength="500"></div>
            </div>
            <button class="btn" type="submit">Registrar movimiento</button>
        </form>
        @endcan
    </div>
</div>
<div class="card">
    <h2>Movimientos de stock</h2>
    @if ($lote->movimientos->isEmpty())<p class="texto-sec">Sin movimientos.</p>@else
    <div class="tabla-wrap"><table class="tabla responsiva">
        <thead><tr><th>Fecha</th><th>Tipo</th><th class="num">Cantidad</th><th class="num">Anterior</th><th class="num">Resultante</th><th>Documento / motivo</th><th>Usuario</th></tr></thead>
        <tbody>@foreach ($lote->movimientos as $m)
            <tr><td class="principal">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                <td data-label="Tipo">{{ \App\Models\MovimientoStock::TIPOS[$m->tipo] }}</td>
                <td data-label="Cantidad" class="num {{ $m->cantidad < 0 ? 'num-rojo' : 'num-verde' }}">{{ $m->cantidad > 0 ? '+' : '' }}{{ number_format($m->cantidad) }}</td>
                <td data-label="Anterior" class="num">{{ number_format($m->stock_anterior) }}</td>
                <td data-label="Resultante" class="num">{{ number_format($m->stock_resultante) }}</td>
                <td data-label="Documento">{{ $m->documento }} {{ $m->motivo }}</td>
                <td data-label="Usuario">{{ $m->usuario->name }}</td></tr>
        @endforeach</tbody>
    </table></div>
    @endif
</div>
@endsection
