<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b5cad">
    <title>Sin conexión</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main class="auth">
    <div class="auth-caja" style="text-align:center">
        <div class="auth-logo"><x-icono n="nube" clase="icono-lg"/></div>
        <h1>Sin conexión</h1>
        <p class="sub">Esta página no está disponible sin internet.</p>
        <p>Si estaba realizando un inventario, vuelva a la pantalla de escaneo: sus lecturas se guardan en el celular y se sincronizarán cuando regrese la conexión.</p>
        <button class="btn btn-grande btn-bloque" onclick="history.back()">Volver</button>
        <button class="btn btn-claro btn-bloque" style="margin-top:.5rem" onclick="location.reload()">Reintentar</button>
    </div>
</main>
</body>
</html>
