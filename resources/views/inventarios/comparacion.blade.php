@extends('layouts.app')
@section('titulo', 'Comparación '.$inventario->codigo)
@section('contenido')
<div class="cabecera">
    <div><div class="migas"><a href="{{ route('inventarios.show', $inventario) }}">{{ $inventario->codigo }}</a></div><h1>Comparación de existencias</h1></div>
    @can('reportes.generar')
    <div class="acciones">
        <a class="btn btn-claro" href="{{ route('reportes.generar', ['tipo' => 'diferencias', 'formato' => 'pdf', 'inventario_id' => $inventario->id]) }}"><x-icono n="pdf"/>PDF</a>
        <a class="btn btn-claro" href="{{ route('reportes.generar', ['tipo' => 'diferencias', 'formato' => 'excel', 'inventario_id' => $inventario->id]) }}"><x-icono n="excel"/>Excel</a>
    </div>
    @endcan
</div>
@if ($comparacion['es_preliminar'])
    <div class="alerta alerta-aviso"><x-icono n="alerta"/><div>Vista preliminar: el conteo sigue en proceso. Se compara contra el stock registrado actual; la comparación definitiva se fija al finalizar el conteo.</div></div>
@endif
<div class="alerta alerta-info"><x-icono n="balanza"/><div><strong>Diferencia = stock físico − stock registrado.</strong> <span class="semaforo verde"></span> coincide · <span class="semaforo rojo"></span> faltante · <span class="semaforo amarillo"></span> sobrante.
    Las diferencias no modifican el stock oficial: generan ajustes que requieren autorización.</div></div>
@include('inventarios._resumen')
<div class="card" style="padding:.5rem">@include('inventarios._tabla-comparacion')</div>
@endsection
