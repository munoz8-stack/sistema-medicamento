@extends('layouts.app')
@section('titulo', 'Ajustes de stock')
@section('contenido')
<div class="cabecera"><h1>Ajustes de stock</h1></div>
<div class="alerta alerta-info"><x-icono n="escudo"/><div>Las diferencias de un inventario aprobado <strong>no cambian el stock automáticamente</strong>. Cada ajuste debe ser autorizado; al aplicarse se registra un movimiento y queda en auditoría.</div></div>
<div class="filtros">
    @foreach (['pendiente' => 'Pendientes', 'aplicado' => 'Aplicados', 'rechazado' => 'Rechazados', 'todos' => 'Todos'] as $k => $t)
        <a class="chip {{ $estado === $k ? 'activo' : '' }}" href="{{ route('ajustes.index', ['estado' => $k]) }}">{{ $t }}</a>
    @endforeach
</div>
@if ($ajustes->isEmpty())
    <div class="card vacio"><x-icono n="balanza"/><p>No hay ajustes en este estado.</p></div>
@else
<div class="tabla-wrap card" style="padding:0"><table class="tabla responsiva">
    <thead><tr><th>Medicamento / lote</th><th>Inventario</th><th class="num">Stock sistema</th><th class="num">Stock físico</th><th class="num">Diferencia</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    @foreach ($ajustes as $a)
        <tr class="{{ $a->diferencia < 0 ? 'fila-rojo' : 'fila-amarillo' }}">
            <td class="principal">{{ $a->lote->presentacion->medicamento->nombre_completo }}<br><small>{{ $a->lote->presentacion->descripcion }} · Lote {{ $a->lote->numero_lote }}</small></td>
            <td data-label="Inventario"><a href="{{ route('inventarios.show', $a->inventario) }}">{{ $a->inventario->codigo }}</a></td>
            <td data-label="Stock sistema" class="num">{{ number_format($a->stock_sistema) }}</td>
            <td data-label="Stock físico" class="num">{{ number_format($a->stock_fisico) }}</td>
            <td data-label="Diferencia" class="num {{ $a->diferencia < 0 ? 'num-rojo' : 'num-amarillo' }}">{{ $a->diferencia > 0 ? '+' : '' }}{{ number_format($a->diferencia) }}</td>
            <td data-label="Estado"><span class="badge badge-{{ ['pendiente' => 'amarillo', 'aplicado' => 'verde', 'rechazado' => 'gris'][$a->estado] }}">{{ ucfirst($a->estado) }}</span>
                @if ($a->resolutor)<br><small>{{ $a->resolutor->name }} · {{ $a->resuelto_en->format('d/m/Y H:i') }}</small>@endif
                @if ($a->motivo)<br><small>{{ $a->motivo }}</small>@endif</td>
            <td data-label="">
                @if ($a->estado === 'pendiente' && auth()->user()->tienePermiso('ajustes.autorizar'))
                    <form method="POST" action="{{ route('ajustes.aplicar', $a) }}" data-confirmar="¿Autorizar y aplicar este ajuste al stock oficial?">@csrf
                        <input class="input" name="motivo" placeholder="Motivo / sustento" maxlength="500" style="min-height:38px;margin-bottom:.35rem">
                        <button class="btn btn-sm btn-verde" type="submit">Autorizar</button></form>
                    <form method="POST" action="{{ route('ajustes.rechazar', $a) }}" style="margin-top:.35rem" onsubmit="const m=prompt('Motivo del rechazo:'); if(!m) return false; this.motivo.value=m;">@csrf
                        <input type="hidden" name="motivo"><button class="btn btn-sm btn-claro" type="submit">Rechazar</button></form>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $ajustes->links() }}
@endif
@endsection
