@php
$u = auth()->user();
$items = [
    ['dashboard', 'Dashboard', 'inicio', 'dashboard', true],
    ['inventarios.index', 'Inventario', 'inventario', 'inventarios.*', true],
    ['escaner', 'Escanear medicamentos', 'escanear', 'escaner', true],
    ['medicamentos.index', 'Catálogo de medicamentos', 'pastilla', 'medicamentos.*', $u->tienePermiso('medicamentos.ver')],
    ['lotes.index', 'Lotes y vencimientos', 'calendario', 'lotes.*', $u->tienePermiso('lotes.ver')],
    ['historial', 'Historial', 'historial', 'historial', true],
    ['ajustes.index', 'Ajustes de stock', 'balanza', 'ajustes.*', $u->tienePermiso('ajustes.autorizar') || $u->tienePermiso('inventarios.revisar')],
    ['reportes.index', 'Reportes', 'reporte', 'reportes.*', $u->tienePermiso('reportes.generar')],
    ['usuarios.index', 'Usuarios', 'usuarios', 'usuarios.*', $u->tienePermiso('usuarios.gestionar')],
    ['auditoria.index', 'Auditoría', 'escudo', 'auditoria.*', $u->tienePermiso('auditoria.ver')],
    ['configuracion.index', 'Configuración', 'config', 'configuracion.*', true],
];
@endphp
<aside class="sidebar" id="sidebar" aria-label="Menú principal">
    <div class="marca">
        <div class="logo"><x-icono n="cruz-salud"/></div>
        <div><strong>{{ $cfg->get('nombre_establecimiento') }}</strong><small>{{ $cfg->get('area') }}</small></div>
    </div>
    <ul class="menu">
        @foreach ($items as [$ruta, $texto, $icono, $patron, $visible])
            @if ($visible)
                <li><a href="{{ route($ruta) }}" class="{{ request()->routeIs($patron) ? 'activo' : '' }}"><x-icono n="{{ $icono }}"/>{{ $texto }}</a></li>
            @endif
        @endforeach
    </ul>
    <div class="usuario">
        <strong>{{ $u->name }}</strong>
        <small style="color:#9fbfe0">{{ $u->role->nombre }}</small>
        <form method="POST" action="{{ route('logout') }}" id="formSalir" style="margin-top:.6rem">
            @csrf
            <button class="btn btn-sm btn-claro btn-bloque" type="submit"><x-icono n="salir" clase="icono-sm"/> Cerrar sesión</button>
        </form>
    </div>
</aside>
