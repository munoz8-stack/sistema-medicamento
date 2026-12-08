@extends('layouts.app')
@section('titulo', 'Nuevo inventario')
@section('contenido')
<div class="cabecera"><div><div class="migas"><a href="{{ route('inventarios.index') }}">Inventario</a></div><h1>Nuevo inventario</h1></div></div>
<form method="POST" action="{{ route('inventarios.store') }}" class="card" id="formInv">
    @csrf
    <h2>1. ¿Qué se contabilizará?</h2>
    <label class="lote-opcion"><input type="radio" name="alcance" value="general" @checked(old('alcance', 'general') === 'general')>
        <div><strong>Inventario general</strong><br><small>Todos los medicamentos activos. Los lotes con stock que no se cuenten aparecerán como faltantes.</small></div></label>
    <label class="lote-opcion"><input type="radio" name="alcance" value="parcial" @checked(old('alcance') === 'parcial')>
        <div><strong>Inventario parcial</strong><br><small>Solo los medicamentos que seleccione.</small></div></label>

    <div id="seleccion" class="{{ old('alcance') === 'parcial' ? '' : 'oculto' }}" style="margin-top:.75rem">
        <input class="input" type="search" id="filtroMed" placeholder="Filtrar medicamentos…" aria-label="Filtrar medicamentos" style="margin-bottom:.5rem">
        <div class="grupo-btn" style="margin-bottom:.5rem"><button type="button" class="btn btn-sm btn-claro" id="todos">Marcar visibles</button><button type="button" class="btn btn-sm btn-claro" id="ninguno">Desmarcar todos</button> <span class="texto-sec" id="contSel"></span></div>
        <div style="max-height:340px;overflow-y:auto;border:1px solid var(--gris-100);border-radius:12px;padding:.25rem .75rem">
            @forelse ($medicamentos as $m)
                <label class="check item-med"><input type="checkbox" name="medicamentos[]" value="{{ $m->id }}" @checked(in_array($m->id, old('medicamentos', [])))> {{ $m->nombre_completo }} <small>· {{ $m->forma_farmaceutica }}</small></label>
            @empty
                <p class="texto-sec">No hay medicamentos activos en el catálogo.</p>
            @endforelse
        </div>
    </div>

    <h2 style="margin-top:1.25rem">2. Observaciones</h2>
    <div class="campo"><textarea name="observaciones" class="input" maxlength="1000" placeholder="Opcional: área, estante, motivo del inventario…">{{ old('observaciones') }}</textarea></div>

    <div class="alerta alerta-info"><x-icono n="info"/><div>Se registrará como responsable a <strong>{{ auth()->user()->name }}</strong>, con fecha y hora de inicio actuales.</div></div>
    <button class="btn btn-verde btn-grande btn-bloque" type="submit"><x-icono n="escanear"/>Crear e iniciar escaneo</button>
</form>
@endsection
@push('scripts')
<script>
(function () {
    const sel = document.getElementById('seleccion'), items = [...document.querySelectorAll('.item-med')], cont = document.getElementById('contSel');
    const contar = () => cont.textContent = items.filter(i => i.querySelector('input').checked).length + ' seleccionados';
    document.querySelectorAll('input[name=alcance]').forEach(r => r.addEventListener('change', () => sel.classList.toggle('oculto', r.value !== 'parcial' || !r.checked)));
    document.getElementById('filtroMed').addEventListener('input', e => { const t = e.target.value.toLowerCase(); items.forEach(i => i.classList.toggle('oculto', !i.textContent.toLowerCase().includes(t))); });
    document.getElementById('todos').onclick = () => { items.filter(i => !i.classList.contains('oculto')).forEach(i => i.querySelector('input').checked = true); contar(); };
    document.getElementById('ninguno').onclick = () => { items.forEach(i => i.querySelector('input').checked = false); contar(); };
    items.forEach(i => i.addEventListener('change', contar)); contar();
})();
</script>
@endpush
