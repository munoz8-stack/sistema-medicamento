@extends('layouts.app')
@section('titulo', 'Dashboard')
@section('contenido')
<div class="cabecera">
    <div>
        <div class="migas">{{ now()->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }}</div>
        <h1>Hola, {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</h1>
    </div>
</div>

<div class="accesos">
    @can('inventarios.realizar')
        <a class="acceso verde" href="{{ route('inventarios.create') }}"><x-icono n="mas"/>Nuevo inventario</a>
    @endcan
    <a class="acceso" href="{{ route('escaner') }}"><x-icono n="escanear"/>Escanear medicamento</a>
    @can('medicamentos.gestionar')
        <a class="acceso claro" href="{{ route('medicamentos.create') }}"><x-icono n="pastilla"/>Registrar medicamento</a>
    @endcan
    @can('reportes.generar')
        <a class="acceso claro" href="{{ route('reportes.index') }}"><x-icono n="reporte"/>Consultar reportes</a>
    @endcan
</div>

<section class="stats" aria-label="Indicadores">
    <a class="stat" href="{{ route('medicamentos.index') }}"><span class="ico"><x-icono n="pastilla"/></span><span class="valor">{{ $ind['medicamentos'] }}</span><span class="etiqueta">Medicamentos registrados</span></a>
    <a class="stat verde" href="{{ route('historial') }}"><span class="ico"><x-icono n="inventario"/></span><span class="valor">{{ $ind['inventarios'] }}</span><span class="etiqueta">Inventarios realizados</span></a>
    <a class="stat amarillo" href="{{ route('historial', ['estado' => 'pendiente_revision']) }}"><span class="ico"><x-icono n="historial"/></span><span class="valor">{{ $ind['pendientes'] }}</span><span class="etiqueta">Pendientes de revisión</span></a>
    <a class="stat {{ $ind['stock_bajo'] ? 'rojo' : '' }}" href="{{ route('reportes.generar', ['tipo' => 'stock_bajo', 'formato' => 'ver']) }}"><span class="ico"><x-icono n="caja"/></span><span class="valor">{{ $ind['stock_bajo'] }}</span><span class="etiqueta">Con stock bajo</span></a>
    <a class="stat amarillo" href="{{ route('lotes.index', ['vigencia' => 'por_vencer', 'con_stock' => 1]) }}"><span class="ico"><x-icono n="calendario"/></span><span class="valor">{{ $ind['por_vencer'] }}</span><span class="etiqueta">Lotes por vencer ({{ $ind['dias_alerta'] }} d)</span></a>
    <a class="stat {{ $ind['vencidos'] ? 'rojo' : '' }}" href="{{ route('lotes.index', ['vigencia' => 'vencidos', 'con_stock' => 1]) }}"><span class="ico"><x-icono n="alerta"/></span><span class="valor">{{ $ind['vencidos'] }}</span><span class="etiqueta">Lotes vencidos con stock</span></a>
</section>

@if ($enCurso->isNotEmpty())
<div class="card">
    <div class="card-titulo"><h2>Inventarios en proceso</h2></div>
    <ul class="lista">
        @foreach ($enCurso as $inv)
            <li>
                <x-icono n="inventario" style="color:var(--azul)"/>
                <div class="cuerpo"><strong>{{ $inv->codigo }}</strong><small>{{ $inv->responsable->name }} · desde {{ $inv->fecha_inicio->format('d/m/Y H:i') }}</small></div>
                @can('operar', $inv)<a class="btn btn-sm btn-verde" href="{{ route('inventarios.escanear', $inv) }}">Continuar</a>@endcan
            </li>
        @endforeach
    </ul>
</div>
@endif

<div class="grid-2">
    <div class="card"><div class="card-titulo"><h2>Inventarios realizados por mes</h2></div><div class="grafico"><canvas id="gMes" aria-label="Inventarios por mes"></canvas></div></div>
    <div class="card"><div class="card-titulo"><h2>Diferencias en inventarios</h2><small>unidades</small></div><div class="grafico"><canvas id="gDif" aria-label="Diferencias"></canvas></div></div>
    <div class="card"><div class="card-titulo"><h2>Mayores existencias</h2><small>unidades vigentes</small></div><div class="grafico"><canvas id="gMayor"></canvas></div></div>
    <div class="card"><div class="card-titulo"><h2>Menores existencias</h2><small>unidades vigentes</small></div><div class="grafico"><canvas id="gMenor"></canvas></div></div>
</div>

<div class="card">
    <div class="card-titulo"><h2>Próximos vencimientos</h2><a href="{{ route('lotes.index', ['vigencia' => 'por_vencer', 'con_stock' => 1]) }}" class="btn btn-sm btn-texto">Ver todos</a></div>
    @forelse ($alertas as $l)
        <ul class="lista"><li>
            <x-icono n="calendario" style="color:{{ $l->estaVencido() ? 'var(--rojo)' : 'var(--amarillo)' }}"/>
            <div class="cuerpo"><strong>{{ $l->presentacion->medicamento->nombre_completo }}</strong>
                <small>Lote {{ $l->numero_lote }} · {{ $l->presentacion->descripcion }} · {{ number_format($l->stock_registrado) }} u.</small></div>
            @include('partials.vigencia', ['lote' => $l, 'dias' => $ind['dias_alerta']])
        </li></ul>
    @empty
        <div class="vacio"><x-icono n="check-circulo"/><div>No hay lotes con existencias próximos a vencer.</div></div>
    @endforelse
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/chart.umd.min.js') }}"></script>
<script>
(function () {
    const g = @json($graficos);
    const azul = '#0b5cad', verde = '#14915f', rojo = '#c93a3a', amarillo = '#e0a100';
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.color = '#6b7785';
    Chart.defaults.maintainAspectRatio = false;
    Chart.defaults.datasets.bar.maxBarThickness = 42;
    const ejes = { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } };
    new Chart(gMes, { type: 'bar', data: { labels: g.por_mes.labels, datasets: [{ label: 'Inventarios', data: g.por_mes.data, backgroundColor: azul, borderRadius: 6 }] }, options: { plugins: { legend: { display: false } }, scales: ejes } });
    new Chart(gDif, { type: 'bar', data: { labels: g.diferencias.labels, datasets: [
        { label: 'Faltantes', data: g.diferencias.faltantes, backgroundColor: rojo, borderRadius: 6 },
        { label: 'Sobrantes', data: g.diferencias.sobrantes, backgroundColor: amarillo, borderRadius: 6 }] }, options: { scales: ejes } });
    const h = { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } }, y: { grid: { display: false } } } };
    new Chart(gMayor, { type: 'bar', data: { labels: g.mayores.labels, datasets: [{ data: g.mayores.data, backgroundColor: verde, borderRadius: 6 }] }, options: h });
    new Chart(gMenor, { type: 'bar', data: { labels: g.menores.labels, datasets: [{ data: g.menores.data, backgroundColor: rojo, borderRadius: 6 }] }, options: h });
})();
</script>
@endpush
