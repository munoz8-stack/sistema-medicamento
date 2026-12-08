@extends('layouts.app')
@section('titulo', $historial ? 'Historial de inventarios' : 'Inventario')
@section('contenido')
<div class="cabecera">
    <h1>{{ $historial ? 'Historial de inventarios' : 'Inventarios activos' }}</h1>
    <div class="acciones">
        @if (! $historial)<a class="btn btn-claro" href="{{ route('historial') }}"><x-icono n="historial"/>Historial</a>@endif
        @can('inventarios.realizar')<a class="btn btn-verde" href="{{ route('inventarios.create') }}"><x-icono n="mas"/>Nuevo inventario</a>@endcan
    </div>
</div>

@if ($historial)
<form class="buscador" method="GET">
    <select name="estado" class="input" aria-label="Estado" style="flex:1 1 180px">
        <option value="">Todos los estados</option>
        @foreach (\App\Models\Inventario::ESTADOS as $k => $t)<option value="{{ $k }}" @selected($estado === $k)>{{ $t }}</option>@endforeach
    </select>
    <input type="date" name="desde" value="{{ request('desde') }}" class="input" aria-label="Desde" style="flex:1 1 150px">
    <input type="date" name="hasta" value="{{ request('hasta') }}" class="input" aria-label="Hasta" style="flex:1 1 150px">
    <button class="btn" type="submit"><x-icono n="buscar"/>Filtrar</button>
</form>
@endif

@if ($inventarios->isEmpty())
    <div class="card vacio"><x-icono n="inventario"/>
        <p>{{ $historial ? 'No hay inventarios para los filtros seleccionados.' : 'No hay inventarios en proceso ni pendientes.' }}</p>
        @can('inventarios.realizar')<a class="btn btn-verde btn-grande" href="{{ route('inventarios.create') }}">Iniciar un inventario</a>@endcan
    </div>
@else
<div class="tabla-wrap card" style="padding:0"><table class="tabla responsiva">
    <thead><tr><th>Código</th><th>Estado</th><th>Inicio</th><th>Fin</th><th>Responsable</th><th class="num">Renglones</th><th class="num">Unidades</th><th></th></tr></thead>
    <tbody>
    @foreach ($inventarios as $i)
        <tr>
            <td class="principal"><a href="{{ route('inventarios.show', $i) }}">{{ $i->codigo }}</a> <small>({{ $i->alcance }})</small></td>
            <td data-label="Estado">@include('partials.estado-inventario', ['estado' => $i->estado])</td>
            <td data-label="Inicio">{{ $i->fecha_inicio->format('d/m/Y H:i') }}</td>
            <td data-label="Fin">{{ $i->fecha_fin?->format('d/m/Y H:i') ?? '—' }}</td>
            <td data-label="Responsable">{{ $i->responsable->name }}</td>
            <td data-label="Renglones" class="num">{{ $i->detalles_count }}</td>
            <td data-label="Unidades" class="num">{{ number_format((int) $i->total) }}</td>
            <td data-label="">
                @can('operar', $i)<a class="btn btn-sm btn-verde" href="{{ route('inventarios.escanear', $i) }}"><x-icono n="escanear" clase="icono-sm"/>Contar</a>@endcan
                <a class="btn btn-sm btn-claro" href="{{ route('inventarios.show', $i) }}">Detalle</a>
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $inventarios->links() }}
@endif
@endsection
