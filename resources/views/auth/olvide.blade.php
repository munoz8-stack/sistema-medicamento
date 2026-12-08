@extends('layouts.auth')
@section('titulo', 'Recuperar contraseña')
@section('contenido')
<p>Ingrese su correo y le enviaremos un enlace para crear una nueva contraseña.</p>
<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="campo">
        <label for="email" class="req">Correo electrónico</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" class="input" required autofocus inputmode="email">
    </div>
    <button class="btn btn-grande btn-bloque" type="submit">Enviar enlace</button>
    <p style="text-align:center;margin-top:1rem"><a href="{{ route('login') }}">Volver al inicio de sesión</a></p>
</form>
@endsection
