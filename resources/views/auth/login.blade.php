@extends('layouts.auth')
@section('titulo', 'Iniciar sesión')
@section('contenido')
<form method="POST" action="{{ route('login') }}" novalidate>
    @csrf
    <div class="campo">
        <label for="email" class="req">Correo electrónico</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" class="input @error('email') invalido @enderror" required autofocus autocomplete="username" inputmode="email">
    </div>
    <div class="campo">
        <label for="password" class="req">Contraseña</label>
        <input id="password" type="password" name="password" class="input" required autocomplete="current-password">
    </div>
    <label class="check"><input type="checkbox" name="remember" value="1"> Mantener sesión iniciada</label>
    <button class="btn btn-grande btn-bloque" type="submit" style="margin-top:.75rem">Ingresar</button>
    <p style="text-align:center;margin-top:1rem"><a href="{{ route('password.request') }}">¿Olvidó su contraseña?</a></p>
</form>
@endsection
