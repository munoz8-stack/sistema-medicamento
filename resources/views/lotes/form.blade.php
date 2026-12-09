@extends('layouts.app')
@php $editando = $lote->exists; @endphp
@section('titulo', $editando ? 'Editar lote' : 'Registrar lote')
@section('contenido')
<div class="cabecera"><div><div class="migas"><a href="{{ route('lotes.index') }}">Lotes</a></div><h1>{{ $editando ? 'Editar lote '.$lote->numero_lote : 'Registrar lote' }}</h1></div></div>
<div class="alerta alerta-info"><x-icono n="info"/><div>El número de lote y la fecha de vencimiento se toman del envase: el código de barras EAN-13 no los contiene.</div></div>
<form method="POST" action="{{ $editando ? route('lotes.update', $lote) : route('lotes.store') }}" class="card" novalidate>
    @csrf @if ($editando) @method('PUT') @endif
    @if ($editando)
        <p><strong>{{ $lote->presentacion->medicamento->nombre_completo }}</strong> — {{ $lote->presentacion->descripcion }}</p>
    @else
        <div class="campo">
            <label for="presentacion_id" class="req">Medicamento y presentación</label>
            <select id="presentacion_id" name="presentacion_id" class="input" required>
                <option value="">— Seleccione —</option>
                @foreach ($presentaciones as $p)
                    <option value="{{ $p->id }}" @selected(old('presentacion_id', $presentacionId) == $p->id)>{{ $p->medicamento->nombre_completo }} — {{ $p->descripcion }} ({{ $p->unidades_por_caja }} u.)</option>
                @endforeach
            </select>
        </div>
    @endif
    <button type="button" class="btn btn-verde btn-bloque btn-camara-lote" data-leer-lote data-lote="numero_lote" data-vence="fecha_vencimiento" data-fab="fecha_fabricacion">
        <x-icono n="camara"/>Leer lote y vencimiento con la cámara</button>
    <div class="fila-form tres">
        <div class="campo"><label for="numero_lote" class="req">Número de lote</label>
            <input id="numero_lote" name="numero_lote" class="input mono" value="{{ old('numero_lote', $lote->numero_lote) }}" required maxlength="60" autocapitalize="characters"></div>
        <div class="campo"><label for="fecha_fabricacion">Fecha de fabricación</label>
            <input id="fecha_fabricacion" type="date" name="fecha_fabricacion" class="input" value="{{ old('fecha_fabricacion', $lote->fecha_fabricacion?->format('Y-m-d')) }}"></div>
        <div class="campo"><label for="fecha_vencimiento" class="req">Fecha de vencimiento</label>
            <input id="fecha_vencimiento" type="date" name="fecha_vencimiento" class="input" value="{{ old('fecha_vencimiento', $lote->fecha_vencimiento?->format('Y-m-d')) }}" required></div>
    </div>
    @if ($editando)
        <div class="campo"><label for="estado" class="req">Estado</label>
            <select id="estado" name="estado" class="input">@foreach (\App\Models\Lote::ESTADOS as $k => $t)<option value="{{ $k }}" @selected(old('estado', $lote->estado) === $k)>{{ $t }}</option>@endforeach</select></div>
        <p class="texto-sec">El stock solo se modifica mediante movimientos registrados o ajustes autorizados.</p>
    @elseif (auth()->user()->tienePermiso('lotes.gestionar'))
        <div class="fila-form">
            <div class="campo"><label for="stock_inicial">Stock inicial (unidades)</label>
                <input id="stock_inicial" type="number" min="0" name="stock_inicial" class="input" value="{{ old('stock_inicial', 0) }}" inputmode="numeric">
                <div class="ayuda">Queda registrado como movimiento "stock inicial".</div></div>
            <div class="campo"><label for="documento">Documento de sustento</label>
                <input id="documento" name="documento" class="input" value="{{ old('documento') }}" maxlength="80" placeholder="Guía de remisión, PECOSA…"></div>
        </div>
    @endif
    <div class="grupo-btn"><button class="btn btn-verde btn-grande" type="submit"><x-icono n="check"/>Guardar</button>
        <a class="btn btn-claro btn-grande" href="{{ $editando ? route('lotes.show', $lote) : route('lotes.index') }}">Cancelar</a></div>
</form>
@endsection
@push('scripts')
<script src="{{ asset('vendor/zxing.min.js') }}"></script>
<script src="{{ asset('js/barcode.js') }}?v={{ filemtime(public_path('js/barcode.js')) }}"></script>
<script src="{{ asset('js/lote-ocr.js') }}?v={{ filemtime(public_path('js/lote-ocr.js')) }}"></script>
<script src="{{ asset('js/lote-camara.js') }}?v={{ filemtime(public_path('js/lote-camara.js')) }}"></script>
@endpush
