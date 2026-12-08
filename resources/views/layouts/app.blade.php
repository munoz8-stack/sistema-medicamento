<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b5cad">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Inventario">
    <title>@yield('titulo', 'Inicio') · {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    @stack('head')
</head>
<body>
<div class="barra-carga" id="barraCarga"></div>
<div class="app">
    @include('partials.sidebar')
    <div class="velo oculto" id="velo"></div>

    <header class="topbar">
        <button class="btn-icono solo-movil" id="btnMenu" aria-label="Abrir menú"><x-icono n="menu"/></button>
        <div class="titulo">@yield('titulo', 'Inicio')</div>
        <span class="estado-red" id="estadoRed" role="status">En línea</span>
    </header>

    <div class="contenido-wrap">
        <main class="contenido" id="contenido">
            <div class="instalar no-imprimir" id="avisoInstalar">
                <x-icono n="instalar" clase="icono-lg" style="color:var(--azul)"/>
                <div class="cuerpo"><strong>Instale la aplicación</strong><br><small>Acceso directo en su celular y uso sin conexión durante el inventario.</small></div>
                <button class="btn btn-sm" id="btnInstalar">Instalar</button>
                <button class="btn-icono" id="btnCerrarInstalar" aria-label="Cerrar"><x-icono n="cerrar" clase="icono-sm"/></button>
            </div>
            @include('partials.flash')
            @yield('contenido')
        </main>
    </div>

    @include('partials.bottomnav')
</div>
<div class="toasts" id="toasts" aria-live="polite"></div>

<script>
    window.APP = {
        base: @json(url('/')),
        csrf: @json(csrf_token()),
        usuario: @json(auth()->id()),
        swUrl: @json(asset('sw.js')),
        rutas: { csrf: @json(route('login')) }
    };
</script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
@stack('scripts')
</body>
</html>
