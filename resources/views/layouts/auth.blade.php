<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#06325f">
    <title>@yield('titulo') · {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<main class="auth">
    <div class="auth-caja">
        <div class="auth-logo"><x-icono n="cruz-salud" clase="icono-lg"/></div>
        <h1>{{ $cfg->get('nombre_establecimiento') }}</h1>
        <p class="sub">{{ $cfg->get('area') }} · Inventario de medicamentos</p>
        @include('partials.flash')
        @yield('contenido')
    </div>
</main>
<script>
    // Evita doble envío y muestra indicador de carga
    document.querySelectorAll('form').forEach(f => f.addEventListener('submit', () => {
        const b = f.querySelector('button[type=submit]'); if (b) { b.disabled = true; b.insertAdjacentHTML('afterbegin', '<span class="spinner"></span>'); }
    }));
    if ('serviceWorker' in navigator) navigator.serviceWorker.register(@json(asset('sw.js')));
</script>
</body>
</html>
