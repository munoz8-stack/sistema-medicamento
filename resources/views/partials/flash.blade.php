@if (session('ok'))
    <div class="alerta alerta-ok" role="status"><x-icono n="check-circulo"/><div>{{ session('ok') }}</div></div>
@endif
@if (session('error'))
    <div class="alerta alerta-error" role="alert"><x-icono n="error"/><div>{{ session('error') }}</div></div>
@endif
@if ($errors->any())
    <div class="alerta alerta-error" role="alert"><x-icono n="alerta"/>
        <div><strong>Revise los datos ingresados:</strong>
            <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    </div>
@endif
