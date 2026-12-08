@extends('layouts.app')
@section('titulo', 'Auditoría')
@section('contenido')
<div class="cabecera"><h1>Registro de auditoría</h1></div>
<form class="buscador" method="GET">
    <select name="accion" class="input" style="flex:1 1 180px" aria-label="Tipo de acción">
        <option value="">Todas las acciones</option>
        @foreach (['auth' => 'Accesos', 'inventario' => 'Inventarios', 'ajuste' => 'Ajustes', 'stock' => 'Movimientos de stock', 'medicamento' => 'Medicamentos', 'lote' => 'Lotes', 'usuario' => 'Usuarios', 'configuracion' => 'Configuración', 'backup' => 'Copias de seguridad', 'reporte' => 'Reportes'] as $k => $t)
            <option value="{{ $k }}" @selected(request('accion') === $k)>{{ $t }}</option>
        @endforeach
    </select>
    <input type="date" name="desde" value="{{ request('desde') }}" class="input" style="flex:1 1 150px" aria-label="Desde">
    <input type="date" name="hasta" value="{{ request('hasta') }}" class="input" style="flex:1 1 150px" aria-label="Hasta">
    <button class="btn" type="submit"><x-icono n="buscar"/>Filtrar</button>
</form>
<div class="tabla-wrap card" style="padding:0"><table class="tabla responsiva">
    <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>Descripción</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($registros as $a)
        <tr><td class="principal">{{ $a->created_at->format('d/m/Y H:i:s') }}</td>
            <td data-label="Usuario">{{ $a->usuario?->name ?? '—' }}</td>
            <td data-label="Acción"><span class="badge badge-azul">{{ $a->accion }}</span></td>
            <td data-label="Entidad">{{ $a->entidad }}{{ $a->entidad_id ? ' #'.$a->entidad_id : '' }}</td>
            <td data-label="Descripción">{{ $a->descripcion }}</td>
            <td data-label="IP" class="mono">{{ $a->ip }}</td></tr>
    @empty
        <tr><td colspan="6" class="vacio">Sin registros.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $registros->links() }}
@endsection
