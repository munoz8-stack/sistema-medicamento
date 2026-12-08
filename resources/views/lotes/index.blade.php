@extends('layouts.app')
@section('titulo', 'Lotes y vencimientos')
@section('contenido')
<div class="cabecera">
    <h1>Lotes y vencimientos</h1>
    @can('lotes.crear')<div class="acciones"><a class="btn btn-verde" href="{{ route('lotes.create') }}"><x-icono n="mas"/>Registrar lote</a></div>@endcan
</div>

<div class="stats" style="grid-template-columns:repeat(2,1fr)">
    <a class="stat {{ $conteo['vencidos'] ? 'rojo' : '' }}" href="{{ route('lotes.index', ['vigencia' => 'vencidos', 'con_stock' => 1]) }}"><span class="valor">{{ $conteo['vencidos'] }}</span><span class="etiqueta">Lotes vencidos con stock</span></a>
    <a class="stat amarillo" href="{{ route('lotes.index', ['vigencia' => 'por_vencer', 'con_stock' => 1]) }}"><span class="valor">{{ $conteo['por_vencer'] }}</span><span class="etiqueta">Vencen en {{ $dias }} días o menos</span></a>
</div>

<form class="buscador" method="GET">
    <input class="input" type="search" name="q" value="{{ $q }}" placeholder="Número de lote o medicamento" aria-label="Buscar lote">
    <input type="hidden" name="vigencia" value="{{ $filtro }}">
    <label class="check"><input type="checkbox" name="con_stock" value="1" @checked(request('con_stock'))> Solo con stock</label>
    <button class="btn" type="submit"><x-icono n="buscar"/>Buscar</button>
</form>
<div class="filtros">
    @foreach (['todos' => 'Todos', 'vencidos' => 'Vencidos', 'por_vencer' => 'Próximos a vencer', 'vigentes' => 'Vigentes'] as $k => $t)
        <a class="chip {{ $filtro === $k ? 'activo' : '' }}" href="{{ request()->fullUrlWithQuery(['vigencia' => $k, 'page' => null]) }}">{{ $t }}</a>
    @endforeach
</div>

@if ($lotes->isEmpty())
    <div class="card vacio"><x-icono n="calendario"/><p>No hay lotes para este filtro.</p></div>
@else
<div class="tabla-wrap card" style="padding:0"><table class="tabla responsiva">
    <thead><tr><th>Medicamento</th><th>Presentación</th><th>Lote</th><th>Fabricación</th><th>Vencimiento</th><th>Vigencia</th><th class="num">Stock (u.)</th><th class="num">Equivalente</th><th>Estado</th></tr></thead>
    <tbody>
    @foreach ($lotes as $l)
        @php [$cj, $su] = $l->equivalenteCajas(); @endphp
        <tr class="{{ $l->estaVencido() && $l->stock_registrado ? 'fila-rojo' : '' }}">
            <td class="principal"><a href="{{ route('lotes.show', $l) }}">{{ $l->presentacion->medicamento->nombre_completo }}</a></td>
            <td data-label="Presentación">{{ $l->presentacion->descripcion }}</td>
            <td data-label="Lote" class="mono">{{ $l->numero_lote }}</td>
            <td data-label="Fabricación">{{ $l->fecha_fabricacion?->format('d/m/Y') ?? '—' }}</td>
            <td data-label="Vencimiento">{{ $l->fecha_vencimiento->format('d/m/Y') }}</td>
            <td data-label="Vigencia">@include('partials.vigencia', ['lote' => $l, 'dias' => $dias])</td>
            <td data-label="Stock" class="num">{{ number_format($l->stock_registrado) }}</td>
            <td data-label="Equivalente" class="num">{{ $cj }} cj + {{ $su }} u.</td>
            <td data-label="Estado">{{ \App\Models\Lote::ESTADOS[$l->estado] }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $lotes->links() }}
@endif
@endsection
