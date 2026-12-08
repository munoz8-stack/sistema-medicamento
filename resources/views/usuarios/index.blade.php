@extends('layouts.app')
@section('titulo', 'Usuarios')
@section('contenido')
<div class="cabecera"><h1>Usuarios</h1><div class="acciones"><a class="btn btn-verde" href="{{ route('usuarios.create') }}"><x-icono n="mas"/>Nuevo usuario</a></div></div>
<form class="buscador" method="GET"><input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="Nombre o correo" aria-label="Buscar usuario"><button class="btn" type="submit"><x-icono n="buscar"/>Buscar</button></form>
<div class="tabla-wrap card" style="padding:0"><table class="tabla responsiva">
    <thead><tr><th>Nombre</th><th>Correo</th><th>DNI</th><th>Rol</th><th>Último acceso</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    @foreach ($usuarios as $u)
        <tr>
            <td class="principal">{{ $u->name }}</td>
            <td data-label="Correo">{{ $u->email }}</td>
            <td data-label="DNI">{{ $u->dni ?? '—' }}</td>
            <td data-label="Rol"><span class="badge badge-azul">{{ $u->role->nombre }}</span></td>
            <td data-label="Último acceso">{{ $u->ultimo_acceso?->format('d/m/Y H:i') ?? 'Nunca' }}</td>
            <td data-label="Estado">{!! $u->activo ? '<span class="badge badge-verde">Activo</span>' : '<span class="badge badge-gris">Desactivado</span>' !!}</td>
            <td data-label="">
                <a class="btn btn-sm btn-claro" href="{{ route('usuarios.edit', $u) }}">Editar</a>
                @if ($u->id !== auth()->id())
                <form method="POST" action="{{ route('usuarios.estado', $u) }}" style="display:inline" data-confirmar="¿{{ $u->activo ? 'Desactivar' : 'Activar' }} la cuenta de {{ $u->name }}?">@csrf @method('PATCH')
                    <button class="btn btn-sm {{ $u->activo ? 'btn-amarillo' : 'btn-verde' }}" type="submit">{{ $u->activo ? 'Desactivar' : 'Activar' }}</button></form>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div>
{{ $usuarios->links() }}
<div class="card">
    <h2>Roles y permisos</h2>
    <div class="grid-3">
        @foreach ($roles as $rol)
            <div><h3>{{ $rol->nombre }}</h3><p class="texto-sec">{{ $rol->descripcion }}</p>
                <ul style="padding-left:1.1rem;margin:0;font-size:.9rem">@foreach ($rol->permissions as $p)<li>{{ $p->nombre }}</li>@endforeach</ul></div>
        @endforeach
    </div>
</div>
@endsection
