@extends('layouts.app')
@section('titulo', $medicamento->dci.' '.$medicamento->concentracion)
@section('contenido')
<div class="cabecera">
    <div>
        <div class="migas"><a href="{{ route('medicamentos.index') }}">Catálogo</a></div>
        <h1>{{ $medicamento->dci }} {{ $medicamento->concentracion }}</h1>
        @if ($medicamento->nombre_comercial)<div class="texto-sec">{{ $medicamento->nombre_comercial }}</div>@endif
    </div>
    @can('medicamentos.gestionar')
    <div class="acciones">
        <a class="btn btn-claro" href="{{ route('medicamentos.edit', $medicamento) }}"><x-icono n="editar"/>Editar</a>
        <form method="POST" action="{{ route('medicamentos.estado', $medicamento) }}">@csrf @method('PATCH')
            <button class="btn {{ $medicamento->activo ? 'btn-amarillo' : 'btn-verde' }}" type="submit">{{ $medicamento->activo ? 'Desactivar' : 'Activar' }}</button></form>
        <form method="POST" action="{{ route('medicamentos.destroy', $medicamento) }}" data-confirmar="¿Eliminar el medicamento? Si tiene historial solo se desactivará.">@csrf @method('DELETE')
            <button class="btn btn-rojo" type="submit"><x-icono n="basura"/>Eliminar</button></form>
    </div>
    @endcan
</div>

<div class="grid-2">
    <div class="card">
        <h2>Datos del medicamento</h2>
        <dl class="dl">
            <dt>ID</dt><dd>{{ $medicamento->id }}</dd>
            <dt>Nombre genérico (DCI)</dt><dd>{{ $medicamento->dci }}</dd>
            <dt>Nombre comercial</dt><dd>{{ $medicamento->nombre_comercial ?? '—' }}</dd>
            <dt>Concentración</dt><dd>{{ $medicamento->concentracion }}</dd>
            <dt>Forma farmacéutica</dt><dd>{{ $medicamento->forma_farmaceutica }}</dd>
            <dt>Unidad de medida</dt><dd>{{ $medicamento->unidad_medida }}</dd>
            <dt>Laboratorio</dt><dd>{{ $medicamento->laboratorio?->nombre ?? '—' }}</dd>
            <dt>Stock mínimo</dt><dd>{{ number_format($medicamento->stock_minimo) }} u.</dd>
            <dt>Estado</dt><dd>{!! $medicamento->activo ? '<span class="badge badge-verde">Activo</span>' : '<span class="badge badge-gris">Desactivado</span>' !!}</dd>
        </dl>
        @if ($medicamento->descripcion)<p style="margin-top:.75rem">{{ $medicamento->descripcion }}</p>@endif
    </div>
    <div class="card">
        <h2>Existencias registradas</h2>
        @php $lotes = $medicamento->presentaciones->flatMap->lotes; @endphp
        <div class="stats" style="grid-template-columns:repeat(2,1fr);margin:0">
            <div class="stat"><span class="valor">{{ number_format($lotes->filter(fn ($l) => ! $l->estaVencido())->sum('stock_registrado')) }}</span><span class="etiqueta">Unidades vigentes</span></div>
            <div class="stat {{ $lotes->filter(fn ($l) => $l->estaVencido() && $l->stock_registrado > 0)->count() ? 'rojo' : '' }}"><span class="valor">{{ number_format($lotes->filter(fn ($l) => $l->estaVencido())->sum('stock_registrado')) }}</span><span class="etiqueta">Unidades vencidas</span></div>
        </div>
    </div>
</div>

@foreach ($medicamento->presentaciones as $p)
<div class="card">
    <div class="card-titulo">
        <div><h2>{{ $p->descripcion }}</h2><small>{{ $p->unidades_por_caja }} {{ $medicamento->unidad_medida }}(s) por caja</small>
            @unless ($p->activo)<span class="badge badge-gris">Desactivada</span>@endunless</div>
        @can('lotes.crear')<a class="btn btn-sm btn-claro" href="{{ route('lotes.create', ['presentacion_id' => $p->id]) }}"><x-icono n="mas" clase="icono-sm"/>Lote</a>@endcan
    </div>

    <h3>Códigos de barras</h3>
    <div class="grupo-btn" style="margin-bottom:.75rem">
        @forelse ($p->codigosBarras as $cb)
            <span class="badge badge-azul mono" style="font-size:.9rem;padding:.35rem .7rem">{{ $cb->codigo }} · {{ $cb->tipo }}
                @can('medicamentos.gestionar')
                <form method="POST" action="{{ route('codigos.destroy', $cb) }}" data-confirmar="¿Quitar el código {{ $cb->codigo }}?" style="display:inline">@csrf @method('DELETE')
                    <button class="btn-icono" style="width:24px;height:24px" aria-label="Quitar código"><x-icono n="cerrar" clase="icono-sm"/></button></form>
                @endcan
            </span>
        @empty
            <span class="texto-sec">Sin código de barras: no podrá identificarse escaneando.</span>
        @endforelse
    </div>
    @can('medicamentos.gestionar')
    <form method="POST" action="{{ route('codigos.store', $p) }}" class="buscador">@csrf
        @include('partials.escanear-campo', ['id' => 'codigo-'.$p->id, 'name' => 'codigo', 'placeholder' => 'Agregar código EAN/GTIN', 'requerido' => true])
        <button class="btn btn-claro" type="submit"><x-icono n="mas"/>Agregar código</button>
    </form>
    @endcan

    <h3>Lotes</h3>
    @if ($p->lotes->isEmpty())
        <p class="texto-sec">No hay lotes registrados.</p>
    @else
    <div class="tabla-wrap"><table class="tabla responsiva">
        <thead><tr><th>Lote</th><th>Vencimiento</th><th>Vigencia</th><th class="num">Stock registrado</th><th>Estado</th></tr></thead>
        <tbody>@foreach ($p->lotes as $l)
            <tr><td class="principal"><a href="{{ route('lotes.show', $l) }}">{{ $l->numero_lote }}</a></td>
                <td data-label="Vencimiento">{{ $l->fecha_vencimiento->format('d/m/Y') }}</td>
                <td data-label="Vigencia">@include('partials.vigencia', ['lote' => $l, 'dias' => $diasAlerta])</td>
                <td data-label="Stock" class="num">{{ number_format($l->stock_registrado) }}</td>
                <td data-label="Estado">{{ \App\Models\Lote::ESTADOS[$l->estado] }}</td></tr>
        @endforeach</tbody>
    </table></div>
    @endif

    @can('medicamentos.gestionar')
    <details style="margin-top:.75rem"><summary class="btn btn-sm btn-texto">Editar presentación</summary>
        <form method="POST" action="{{ route('presentaciones.update', $p) }}" style="margin-top:.75rem">@csrf @method('PUT')
            <div class="fila-form">
                <div class="campo"><label>Descripción</label><input class="input" name="descripcion" value="{{ $p->descripcion }}" required maxlength="150"></div>
                <div class="campo"><label>Unidades por caja</label><input class="input" type="number" min="1" name="unidades_por_caja" value="{{ $p->unidades_por_caja }}" required></div>
            </div>
            <label class="check"><input type="checkbox" name="activo" value="1" @checked($p->activo)> Presentación activa</label>
            <button class="btn btn-sm" type="submit">Guardar presentación</button>
        </form>
    </details>
    @endcan
</div>
@endforeach

@can('medicamentos.gestionar')
<div class="card">
    <h2>Agregar otra presentación</h2>
    <p class="texto-sec">Un mismo medicamento puede venir en cajas de distinto contenido. Cada presentación tiene su propio código de barras.</p>
    <form method="POST" action="{{ route('presentaciones.store', $medicamento) }}">@csrf
        <div class="fila-form">
            <div class="campo"><label class="req">Presentación</label><input class="input" name="descripcion" required maxlength="150" placeholder="Ej.: Caja x 10 blísteres x 10"></div>
            <div class="campo"><label class="req">Unidades por caja</label><input class="input" type="number" min="1" name="unidades_por_caja" required inputmode="numeric"></div>
            <div class="campo"><label for="codigo-nueva">Código de barras</label>@include('partials.escanear-campo', ['id' => 'codigo-nueva', 'name' => 'codigo_barras'])</div>
        </div>
        <button class="btn btn-verde" type="submit"><x-icono n="mas"/>Agregar presentación</button>
    </form>
</div>
@endcan
@endsection
