@extends('layouts.app')
@section('titulo', 'Catálogo de medicamentos')
@section('contenido')
<div class="cabecera">
    <h1>Catálogo de medicamentos</h1>
    <div class="acciones">
        <a class="btn btn-claro" href="{{ route('escaner', ['consulta' => 1]) }}"><x-icono n="escanear"/>Buscar escaneando</a>
        @can('medicamentos.gestionar')<a class="btn btn-verde" href="{{ route('medicamentos.create') }}"><x-icono n="mas"/>Registrar</a>@endcan
    </div>
</div>

<form class="buscador" method="GET" role="search">
    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Nombre genérico, comercial o código de barras" aria-label="Buscar medicamento">
    <input type="hidden" name="estado" value="{{ $estado }}">
    <button class="btn" type="submit"><x-icono n="buscar"/>Buscar</button>
</form>
<div class="filtros">
    @foreach (['activos' => 'Activos', 'inactivos' => 'Desactivados', 'todos' => 'Todos'] as $k => $t)
        <a class="chip {{ $estado === $k ? 'activo' : '' }}" href="{{ request()->fullUrlWithQuery(['estado' => $k, 'page' => null]) }}">{{ $t }}</a>
    @endforeach
</div>

@if ($medicamentos->isEmpty())
    <div class="card vacio"><x-icono n="pastilla"/>
        <p>{{ $q ? 'No se encontraron medicamentos para «'.$q.'».' : 'Aún no hay medicamentos registrados.' }}</p>
        @can('medicamentos.gestionar')<a class="btn btn-verde" href="{{ route('medicamentos.create', $q && ctype_digit($q) ? ['codigo' => $q] : []) }}">Registrar medicamento</a>@endcan
    </div>
@else
<div class="tabla-wrap card" style="padding:0">
<table class="tabla responsiva">
    <thead><tr><th>Medicamento</th><th>Forma</th><th>Presentaciones</th><th>Código(s)</th><th>Laboratorio</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    @foreach ($medicamentos as $m)
        <tr>
            <td class="principal"><a href="{{ route('medicamentos.show', $m) }}"><strong>{{ $m->dci }} {{ $m->concentracion }}</strong></a>
                @if ($m->nombre_comercial)<br><small>{{ $m->nombre_comercial }}</small>@endif</td>
            <td data-label="Forma">{{ $m->forma_farmaceutica }}</td>
            <td data-label="Presentaciones">{{ $m->presentaciones->map(fn ($p) => $p->descripcion)->implode(', ') }}</td>
            <td data-label="Código" class="mono">{{ $m->presentaciones->flatMap->codigosBarras->pluck('codigo')->implode(', ') ?: '—' }}</td>
            <td data-label="Laboratorio">{{ $m->laboratorio?->nombre ?? '—' }}</td>
            <td data-label="Estado">{!! $m->activo ? '<span class="badge badge-verde">Activo</span>' : '<span class="badge badge-gris">Desactivado</span>' !!}</td>
            <td data-label=""><a class="btn btn-sm btn-claro" href="{{ route('medicamentos.show', $m) }}">Ver</a></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
{{ $medicamentos->links() }}
@endif
@endsection
