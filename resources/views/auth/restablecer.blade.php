@extends('layouts.auth')
@section('titulo', 'Nueva contraseña')
@section('contenido')
<form method="POST" action="{{ route('password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="campo">
        <label for="email" class="req">Correo electrónico</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="input" required>
    </div>
    <div class="campo">
        <label for="password" class="req">Nueva contraseña</label>
        <input id="password" type="password" name="password" class="input" required autocomplete="new-password">
        <div class="ayuda">Mínimo 8 caracteres, con letras y números.</div>
    </div>
    <div class="campo">
        <label for="password_confirmation" class="req">Confirmar contraseña</label>
        <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
    </div>
    <button class="btn btn-grande btn-bloque" type="submit">Guardar contraseña</button>
</form>
@endsection
