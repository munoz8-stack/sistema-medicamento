@extends('layouts.app')
@section('titulo', $r['titulo'])
@section('contenido')
<div class="cabecera">
    <div><div class="migas"><a href="{{ route('reportes.index') }}">Reportes</a></div><h1>{{ $r['titulo'] }}</h1></div>
    <div class="acciones no-imprimir">
        <a class="btn btn-rojo" href="{{ route('reportes.generar', $query + ['formato' => 'pdf']) }}"><x-icono n="pdf"/>PDF</a>
        <a class="btn btn-verde" href="{{ route('reportes.generar', $query + ['formato' => 'excel']) }}"><x-icono n="excel"/>Excel</a>
    </div>
</div>
<div class="card">
    <dl class="dl">
        <dt>Establecimiento</dt><dd>{{ $r['establecimiento'] }}</dd>
        <dt>Área</dt><dd>{{ $r['area'] }}</dd>
        <dt>Fecha del reporte</dt><dd>{{ $r['fecha']->format('d/m/Y H:i') }}</dd>
        <dt>Responsable</dt><dd>{{ $r['responsable'] ?? '—' }}</dd>
        <dt>Detalle</dt><dd>{{ $r['subtitulo'] }}</dd>
    </dl>
</div>
<div class="tabla-wrap card" style="padding:0">@include('reportes._tabla')</div>
@endsection
