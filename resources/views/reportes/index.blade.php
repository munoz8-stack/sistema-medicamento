@extends('layouts.app')
@section('titulo', 'Reportes')
@section('contenido')
<div class="cabecera"><h1>Reportes</h1></div>
<form method="GET" action="{{ route('reportes.generar') }}" class="card" id="formReporte" data-js="1">
    <div class="campo">
        <label for="tipo" class="req">Tipo de reporte</label>
        <select id="tipo" name="tipo" class="input" required>
            @foreach ($tipos as $k => $t)<option value="{{ $k }}" @selected(old('tipo', request('tipo')) === $k)>{{ $t }}</option>@endforeach
        </select>
    </div>
    <div class="fila-form">
        <div class="campo" data-para="inventario">
            <label for="inventario_id">Inventario</label>
            <select id="inventario_id" name="inventario_id" class="input">
                <option value="">El más reciente</option>
                @foreach ($inventarios as $i)<option value="{{ $i->id }}">{{ $i->codigo }} · {{ $i->fecha_inicio->format('d/m/Y') }} · {{ $i->estado_texto }}</option>@endforeach
            </select>
        </div>
        <div class="campo" data-para="medicamento">
            <label for="medicamento_id" class="req">Medicamento</label>
            <select id="medicamento_id" name="medicamento_id" class="input">
                <option value="">— Seleccione —</option>
                @foreach ($medicamentos as $m)<option value="{{ $m->id }}">{{ $m->nombre_completo }}</option>@endforeach
            </select>
        </div>
        <div class="campo" data-para="dias">
            <label for="dias">Días para el vencimiento</label>
            <input id="dias" type="number" name="dias" min="1" max="730" class="input" value="{{ $cfg->int('dias_alerta_vencimiento') }}">
        </div>
        <div class="campo" data-para="fechas"><label for="desde">Desde</label><input id="desde" type="date" name="desde" class="input"></div>
        <div class="campo" data-para="fechas"><label for="hasta">Hasta</label><input id="hasta" type="date" name="hasta" class="input"></div>
    </div>
    <input type="hidden" name="formato" value="ver">
    <div class="grupo-btn">
        <button class="btn btn-grande" type="submit" data-formato="ver"><x-icono n="ojo"/>Ver en pantalla</button>
        <button class="btn btn-grande btn-rojo" type="submit" data-formato="pdf"><x-icono n="pdf"/>Descargar PDF</button>
        <button class="btn btn-grande btn-verde" type="submit" data-formato="excel"><x-icono n="excel"/>Descargar Excel</button>
    </div>
</form>
<div class="card">
    <h2>Contenido de los reportes</h2>
    <p class="texto-sec">Cada reporte incluye el nombre del establecimiento, el área de farmacia, la fecha, el responsable y, por medicamento: código de barras, presentación, cajas cerradas, unidades abiertas, total de unidades, lote y fecha de vencimiento.</p>
</div>
@endsection
@push('scripts')
<script>
(function () {
    const f = document.getElementById('formReporte'), tipo = document.getElementById('tipo');
    const reglas = { inventario: @json($requierenInventario), medicamento: ['inventario_medicamento'], dias: ['proximos_vencer'], fechas: ['historial'] };
    function actualizar() { f.querySelectorAll('[data-para]').forEach(c => c.classList.toggle('oculto', !reglas[c.dataset.para].includes(tipo.value))); }
    tipo.addEventListener('change', actualizar); actualizar();
    f.querySelectorAll('button[data-formato]').forEach(b => b.addEventListener('click', () => { f.formato.value = b.dataset.formato; }));
    f.addEventListener('submit', e => {
        if (tipo.value === 'inventario_medicamento' && !f.medicamento_id.value) { e.preventDefault(); APP.toast('Seleccione el medicamento', 'error'); return; }
        if (f.formato.value !== 'ver') APP.toast('Generando archivo… la descarga comenzará en unos segundos', 'ok');
    });
})();
</script>
@endpush
