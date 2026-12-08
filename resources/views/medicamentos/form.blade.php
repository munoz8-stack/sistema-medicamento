@extends('layouts.app')
@php $editando = $medicamento->exists; @endphp
@section('titulo', $editando ? 'Editar medicamento' : 'Registrar medicamento')
@section('contenido')
<div class="cabecera">
    <div><div class="migas"><a href="{{ route('medicamentos.index') }}">Catálogo</a></div><h1>{{ $editando ? 'Editar medicamento' : 'Registrar medicamento' }}</h1></div>
</div>

@if ($codigo)
    <div class="alerta alerta-info"><x-icono n="info"/><div>El código <strong class="mono">{{ $codigo }}</strong> no está registrado. Complete los datos tomándolos del envase.
        El código de barras no contiene el nombre, la concentración ni el lote del producto.</div></div>
@endif

<form method="POST" action="{{ $editando ? route('medicamentos.update', $medicamento) : route('medicamentos.store') }}" class="card" novalidate>
    @csrf
    @if ($editando) @method('PUT') @endif
    <input type="hidden" name="volver" value="{{ $volver }}">

    <h2>Identificación</h2>
    <div class="fila-form">
        <div class="campo @error('dci') con-error @enderror">
            <label for="dci" class="req">Nombre genérico (DCI)</label>
            <input id="dci" name="dci" class="input" value="{{ old('dci', $medicamento->dci) }}" required maxlength="200" placeholder="Ej.: Paracetamol">
            @error('dci')<div class="error-campo">{{ $message }}</div>@enderror
        </div>
        <div class="campo">
            <label for="nombre_comercial">Nombre comercial</label>
            <input id="nombre_comercial" name="nombre_comercial" class="input" value="{{ old('nombre_comercial', $medicamento->nombre_comercial) }}" maxlength="200">
        </div>
    </div>
    <div class="fila-form tres">
        <div class="campo @error('concentracion') con-error @enderror">
            <label for="concentracion" class="req">Concentración</label>
            <input id="concentracion" name="concentracion" class="input" value="{{ old('concentracion', $medicamento->concentracion) }}" required maxlength="100" placeholder="Ej.: 500 mg">
        </div>
        <div class="campo">
            <label for="forma_farmaceutica" class="req">Forma farmacéutica</label>
            <input id="forma_farmaceutica" name="forma_farmaceutica" list="formas" class="input" value="{{ old('forma_farmaceutica', $medicamento->forma_farmaceutica) }}" required maxlength="80">
            <datalist id="formas">@foreach (\App\Models\Medicamento::FORMAS as $f)<option value="{{ $f }}">@endforeach</datalist>
        </div>
        <div class="campo">
            <label for="unidad_medida" class="req">Unidad de medida</label>
            <input id="unidad_medida" name="unidad_medida" list="unidades" class="input" value="{{ old('unidad_medida', $medicamento->unidad_medida) }}" required maxlength="40" placeholder="tableta, frasco, ampolla…">
            <datalist id="unidades">@foreach (\App\Models\Medicamento::UNIDADES as $f)<option value="{{ $f }}">@endforeach</datalist>
        </div>
    </div>
    <div class="fila-form">
        <div class="campo">
            <label for="laboratorio">Laboratorio fabricante</label>
            <input id="laboratorio" name="laboratorio" list="labs" class="input" value="{{ old('laboratorio', $medicamento->laboratorio?->nombre) }}" maxlength="150">
            <datalist id="labs">@foreach ($laboratorios as $l)<option value="{{ $l }}">@endforeach</datalist>
        </div>
        <div class="campo">
            <label for="stock_minimo" class="req">Stock mínimo (unidades)</label>
            <input id="stock_minimo" type="number" min="0" name="stock_minimo" class="input" value="{{ old('stock_minimo', $medicamento->stock_minimo) }}" required inputmode="numeric">
            <div class="ayuda">Se alerta como "stock bajo" cuando las existencias vigentes son menores.</div>
        </div>
    </div>
    <div class="campo">
        <label for="descripcion">Descripción</label>
        <textarea id="descripcion" name="descripcion" class="input" maxlength="2000">{{ old('descripcion', $medicamento->descripcion) }}</textarea>
    </div>

    @if (! $editando)
        <h2>Presentación comercial y código de barras</h2>
        <div class="fila-form tres">
            <div class="campo">
                <label for="presentacion" class="req">Presentación</label>
                <input id="presentacion" name="presentacion" class="input" value="{{ old('presentacion') }}" required maxlength="150" placeholder="Ej.: Caja x 100 tabletas">
            </div>
            <div class="campo">
                <label for="unidades_por_caja" class="req">Unidades por caja</label>
                <input id="unidades_por_caja" type="number" min="1" name="unidades_por_caja" class="input" value="{{ old('unidades_por_caja') }}" required inputmode="numeric">
            </div>
            <div class="campo @error('codigo_barras') con-error @enderror">
                <label for="codigo_barras">Código de barras (GTIN/EAN)</label>
                <input id="codigo_barras" name="codigo_barras" class="input mono" value="{{ old('codigo_barras', $codigo) }}" maxlength="48" inputmode="numeric">
                @error('codigo_barras')<div class="error-campo">{{ $message }}</div>@enderror
            </div>
        </div>
    @else
        <label class="check"><input type="checkbox" name="activo" value="1" @checked(old('activo', $medicamento->activo))> Medicamento activo</label>
    @endif

    <div class="grupo-btn" style="margin-top:1rem">
        <button class="btn btn-verde btn-grande" type="submit"><x-icono n="check"/>Guardar</button>
        <a class="btn btn-claro btn-grande" href="{{ $editando ? route('medicamentos.show', $medicamento) : ($volver ?: route('medicamentos.index')) }}">Cancelar</a>
    </div>
</form>
@endsection
