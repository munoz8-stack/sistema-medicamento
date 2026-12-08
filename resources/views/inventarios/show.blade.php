@extends('layouts.app')
@section('titulo', 'Inventario '.$inventario->codigo)
@section('contenido')
<div class="cabecera">
    <div><div class="migas"><a href="{{ route('inventarios.index') }}">Inventario</a></div>
        <h1>{{ $inventario->codigo }} @include('partials.estado-inventario', ['estado' => $inventario->estado])</h1></div>
    <div class="acciones">
        @can('operar', $inventario)<a class="btn btn-verde" href="{{ route('inventarios.escanear', $inventario) }}"><x-icono n="escanear"/>Continuar conteo</a>@endcan
        <a class="btn btn-claro" href="{{ route('inventarios.comparacion', $inventario) }}"><x-icono n="balanza"/>Comparación</a>
        @can('reportes.generar')
            <a class="btn btn-claro" href="{{ route('reportes.generar', ['tipo' => 'inventario_lote', 'formato' => 'pdf', 'inventario_id' => $inventario->id]) }}"><x-icono n="pdf"/>PDF</a>
            <a class="btn btn-claro" href="{{ route('reportes.generar', ['tipo' => 'inventario_lote', 'formato' => 'excel', 'inventario_id' => $inventario->id]) }}"><x-icono n="excel"/>Excel</a>
        @endcan
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <h2>Datos del inventario</h2>
        <dl class="dl">
            <dt>Código</dt><dd>{{ $inventario->codigo }}</dd>
            <dt>Alcance</dt><dd>{{ $inventario->alcance === 'general' ? 'General (todos los activos)' : 'Parcial ('.$inventario->medicamentos->count().' medicamentos)' }}</dd>
            <dt>Inicio</dt><dd>{{ $inventario->fecha_inicio->format('d/m/Y H:i') }}</dd>
            <dt>Finalización</dt><dd>{{ $inventario->fecha_fin?->format('d/m/Y H:i') ?? '—' }}</dd>
            <dt>Responsable</dt><dd>{{ $inventario->responsable->name }}</dd>
            <dt>Estado</dt><dd>{{ $inventario->estado_texto }}</dd>
            @if ($inventario->revisor)<dt>Revisado por</dt><dd>{{ $inventario->revisor->name }} · {{ $inventario->fecha_revision?->format('d/m/Y H:i') }}</dd>@endif
            @if ($inventario->observacion_revision)<dt>Obs. de revisión</dt><dd>{{ $inventario->observacion_revision }}</dd>@endif
            @if ($inventario->observaciones)<dt>Observaciones</dt><dd>{{ $inventario->observaciones }}</dd>@endif
        </dl>
    </div>

    <div class="card">
        <h2>Acciones</h2>
        @can('finalizar', $inventario)
            <form method="POST" action="{{ route('inventarios.finalizar', $inventario) }}" class="js-finalizar" data-inventario="{{ $inventario->id }}" data-confirmar="¿Finalizar el conteo y enviarlo a revisión? Ya no podrá escanear en este inventario.">@csrf
                <input type="hidden" name="pendientes" value="0">
                <div class="campo"><label>Observaciones finales</label><textarea class="input" name="observaciones" maxlength="1000">{{ $inventario->observaciones }}</textarea></div>
                <div class="alerta alerta-aviso oculto js-aviso-pendientes"><x-icono n="sync"/><div>Hay operaciones de este celular pendientes de sincronizar. Conéctese a internet antes de finalizar.</div></div>
                <button class="btn btn-verde btn-bloque" type="submit"><x-icono n="enviar"/>Finalizar conteo y enviar a revisión</button>
            </form>
        @endcan
        @can('revisar', $inventario)
            <form method="POST" action="{{ route('inventarios.aprobar', $inventario) }}" data-confirmar="¿Aprobar el inventario? Quedará bloqueado y las diferencias pasarán a ajustes pendientes de autorización.">@csrf
                <div class="campo"><label>Comentario de revisión</label><textarea class="input" name="observacion" maxlength="1000"></textarea></div>
                <button class="btn btn-verde btn-bloque" type="submit"><x-icono n="check"/>Aprobar inventario</button>
            </form>
            <form method="POST" action="{{ route('inventarios.observar', $inventario) }}" style="margin-top:.75rem">@csrf
                <div class="campo"><label class="req">Observación (motivo para devolverlo)</label><textarea class="input" name="observacion" required maxlength="1000"></textarea></div>
                <button class="btn btn-amarillo btn-bloque" type="submit">Observar y devolver</button>
            </form>
        @endcan
        @can('reabrir', $inventario)
            <form method="POST" action="{{ route('inventarios.reabrir', $inventario) }}">@csrf
                <button class="btn btn-bloque" type="submit"><x-icono n="deshacer"/>Reabrir para corregir</button></form>
        @endcan
        @can('anular', $inventario)
            <details style="margin-top:.75rem"><summary class="btn btn-sm btn-texto" style="color:var(--rojo)">Anular inventario</summary>
                <form method="POST" action="{{ route('inventarios.anular', $inventario) }}" data-confirmar="¿Anular el inventario? Esta acción no se puede deshacer.">@csrf
                    <div class="campo"><label class="req">Motivo</label><textarea class="input" name="motivo" required maxlength="1000"></textarea></div>
                    <button class="btn btn-rojo btn-bloque" type="submit">Anular</button></form>
            </details>
        @endcan
        @if ($inventario->estado === 'aprobado')
            <div class="alerta alerta-ok"><x-icono n="escudo"/><div>Inventario aprobado: su detalle está bloqueado y no admite modificaciones.</div></div>
            @if ($inventario->ajustes->isNotEmpty())
                <p>{{ $inventario->ajustes->where('estado', 'pendiente')->count() }} ajuste(s) pendientes de autorización.
                    @if (auth()->user()->tienePermiso('ajustes.autorizar') || auth()->user()->tienePermiso('inventarios.revisar'))<a href="{{ route('ajustes.index') }}">Ver ajustes</a>@endif</p>
            @endif
        @endif
        @if (in_array($inventario->estado, ['anulado']))<p class="texto-sec">Inventario anulado.</p>@endif
    </div>
</div>

@include('inventarios._resumen')

@if ($conflictos->isNotEmpty())
<div class="card">
    <h2>Operaciones rechazadas o en conflicto</h2>
    <ul class="lista">@foreach ($conflictos as $c)
        <li><x-icono n="alerta" style="color:var(--amarillo)"/><div class="cuerpo"><strong>{{ ucfirst(str_replace('_', ' ', $c->tipo)) }} · {{ $c->estado }}</strong><small>{{ $c->mensaje }} — {{ $c->created_at->format('d/m/Y H:i:s') }}{{ $c->offline ? ' · enviada sin conexión' : '' }}</small></div></li>
    @endforeach</ul>
</div>
@endif

<div class="card" style="padding:.5rem">
    <div class="card-titulo" style="padding:.5rem"><h2>Detalle por medicamento, presentación y lote</h2></div>
    @include('inventarios._tabla-comparacion')
</div>
@endsection
