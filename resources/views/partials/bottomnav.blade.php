<nav class="bottomnav no-imprimir" aria-label="Navegación rápida">
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'activo' : '' }}"><x-icono n="inicio"/>Inicio</a>
    <a href="{{ route('inventarios.index') }}" class="{{ request()->routeIs('inventarios.*') ? 'activo' : '' }}"><x-icono n="inventario"/>Inventario</a>
    <a href="{{ route('escaner') }}" aria-label="Escanear"><span class="fab"><x-icono n="escanear"/></span><span class="fab-texto">Escanear</span></a>
    <a href="{{ route('medicamentos.index') }}" class="{{ request()->routeIs('medicamentos.*') ? 'activo' : '' }}"><x-icono n="pastilla"/>Catálogo</a>
    <button type="button" id="btnMenu2"><x-icono n="menu"/>Menú</button>
</nav>
