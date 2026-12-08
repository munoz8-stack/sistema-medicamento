@extends('layouts.app')
@php $editando = $usuario->exists; @endphp
@section('titulo', $editando ? 'Editar usuario' : 'Nuevo usuario')
@section('contenido')
<div class="cabecera"><div><div class="migas"><a href="{{ route('usuarios.index') }}">Usuarios</a></div><h1>{{ $editando ? 'Editar usuario' : 'Nuevo usuario' }}</h1></div></div>
<form method="POST" action="{{ $editando ? route('usuarios.update', $usuario) : route('usuarios.store') }}" class="card" novalidate>
    @csrf @if ($editando) @method('PUT') @endif
    <div class="fila-form">
        <div class="campo"><label for="name" class="req">Nombre completo</label><input id="name" name="name" class="input" value="{{ old('name', $usuario->name) }}" required maxlength="120"></div>
        <div class="campo"><label for="email" class="req">Correo electrónico</label><input id="email" type="email" name="email" class="input" value="{{ old('email', $usuario->email) }}" required maxlength="150"></div>
        <div class="campo"><label for="dni">DNI</label><input id="dni" name="dni" class="input" value="{{ old('dni', $usuario->dni) }}" inputmode="numeric" maxlength="8" pattern="\d{8}"></div>
        <div class="campo"><label for="role_id" class="req">Rol</label>
            <select id="role_id" name="role_id" class="input" required>@foreach ($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id', $usuario->role_id) == $r->id)>{{ $r->nombre }}</option>@endforeach</select></div>
        <div class="campo"><label for="password" class="{{ $editando ? '' : 'req' }}">Contraseña</label><input id="password" type="password" name="password" class="input" autocomplete="new-password">
            <div class="ayuda">{{ $editando ? 'Déjela vacía para no cambiarla. ' : '' }}Mínimo 8 caracteres con letras y números.</div></div>
        <div class="campo"><label for="password_confirmation">Confirmar contraseña</label><input id="password_confirmation" type="password" name="password_confirmation" class="input" autocomplete="new-password"></div>
    </div>
    <div class="grupo-btn"><button class="btn btn-verde btn-grande" type="submit"><x-icono n="check"/>Guardar</button><a class="btn btn-claro btn-grande" href="{{ route('usuarios.index') }}">Cancelar</a></div>
</form>
@endsection
