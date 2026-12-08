@extends('layouts.app')
@section('titulo', 'Configuración')
@section('contenido')
<div class="cabecera"><h1>Configuración</h1></div>
<div class="grid-2">
@can('configuracion.gestionar')
<form method="POST" action="{{ route('configuracion.update') }}" class="card" novalidate>
    @csrf @method('PUT')
    <h2>Establecimiento</h2>
    <div class="campo"><label class="req" for="ne">Nombre de la posta de salud</label><input id="ne" class="input" name="nombre_establecimiento" value="{{ old('nombre_establecimiento', $valores['nombre_establecimiento']) }}" required maxlength="150"></div>
    <div class="campo"><label class="req" for="ar">Área</label><input id="ar" class="input" name="area" value="{{ old('area', $valores['area']) }}" required maxlength="100"></div>
    <div class="campo"><label for="di">Dirección</label><input id="di" class="input" name="direccion" value="{{ old('direccion', $valores['direccion']) }}" maxlength="200"></div>
    <h2>Alertas y escáner</h2>
    <div class="fila-form">
        <div class="campo"><label class="req" for="dv">Alerta de vencimiento (días)</label><input id="dv" type="number" min="1" max="730" class="input" name="dias_alerta_vencimiento" value="{{ old('dias_alerta_vencimiento', $valores['dias_alerta_vencimiento']) }}"></div>
        <div class="campo"><label class="req" for="pm">Pausa entre lecturas (ms)</label><input id="pm" type="number" min="800" max="10000" step="100" class="input" name="escaneo_pausa_ms" value="{{ old('escaneo_pausa_ms', $valores['escaneo_pausa_ms']) }}">
            <div class="ayuda">Evita contar dos veces la misma caja. Además, la caja debe salir del encuadre.</div></div>
    </div>
    <label class="check"><input type="checkbox" name="escaneo_sonido" value="1" @checked($valores['escaneo_sonido'] === '1')> Sonido de confirmación</label>
    <label class="check"><input type="checkbox" name="escaneo_vibracion" value="1" @checked($valores['escaneo_vibracion'] === '1')> Vibración de confirmación</label>
    <button class="btn btn-verde" type="submit" style="margin-top:.75rem"><x-icono n="check"/>Guardar configuración</button>
</form>
@endcan

<div>
    <form method="POST" action="{{ route('password.cambiar') }}" class="card" novalidate>
        @csrf @method('PUT')
        <h2>Mi cuenta</h2>
        <p><strong>{{ auth()->user()->name }}</strong><br><small>{{ auth()->user()->email }} · {{ auth()->user()->role->nombre }}</small></p>
        <div class="campo"><label class="req" for="actual">Contraseña actual</label><input id="actual" type="password" name="actual" class="input" required autocomplete="current-password"></div>
        <div class="campo"><label class="req" for="np">Nueva contraseña</label><input id="np" type="password" name="password" class="input" required autocomplete="new-password"></div>
        <div class="campo"><label class="req" for="npc">Confirmar nueva contraseña</label><input id="npc" type="password" name="password_confirmation" class="input" required autocomplete="new-password"></div>
        <button class="btn" type="submit"><x-icono n="llave"/>Cambiar contraseña</button>
    </form>

    @can('configuracion.gestionar')
    <div class="card">
        <h2>Copias de seguridad</h2>
        <p class="texto-sec">Respaldo completo de PostgreSQL (pg_dump). También se genera automáticamente cada día a las 23:30 si el programador de tareas está activo.</p>
        <form method="POST" action="{{ route('configuracion.backup') }}">@csrf<button class="btn btn-claro" type="submit"><x-icono n="descargar"/>Generar copia ahora</button></form>
        @if ($backups)
        <ul class="lista" style="margin-top:.75rem">@foreach (array_slice($backups, 0, 10) as $b)
            <li><x-icono n="escudo" style="color:var(--verde)"/><div class="cuerpo"><strong class="mono" style="font-size:.85rem">{{ $b['nombre'] }}</strong><small>{{ date('d/m/Y H:i', $b['fecha']) }} · {{ number_format($b['tamano'] / 1024, 1) }} KB</small></div>
                <a class="btn btn-sm btn-claro" href="{{ route('configuracion.backup.descargar', $b['nombre']) }}" download>Descargar</a></li>
        @endforeach</ul>
        @endif
    </div>
    @endcan

    <div class="card">
        <h2>Aplicación</h2>
        <p class="texto-sec">Para usarla como aplicación, instálela desde el menú del navegador ("Instalar aplicación" o "Agregar a pantalla de inicio").</p>
        <p class="texto-sec">Este sistema no almacena datos de pacientes: su finalidad es exclusivamente el inventario de medicamentos.</p>
    </div>
</div>
</div>
@endsection
