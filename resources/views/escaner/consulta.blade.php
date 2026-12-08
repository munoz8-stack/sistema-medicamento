@extends('layouts.app')
@section('titulo', 'Escanear medicamentos')
@section('contenido')
<div class="cabecera"><h1>Escanear medicamentos</h1></div>

@can('inventarios.realizar')
<div class="card">
    <div class="card-titulo"><h2>Para contar cajas, abra un inventario</h2></div>
    @if ($enCurso->isNotEmpty())
        <ul class="lista">@foreach ($enCurso as $inv)
            <li><x-icono n="inventario" style="color:var(--azul)"/><div class="cuerpo"><strong>{{ $inv->codigo }}</strong><small>{{ $inv->responsable->name }} · {{ $inv->fecha_inicio->format('d/m/Y H:i') }}</small></div>
                <a class="btn btn-sm btn-verde" href="{{ route('inventarios.escanear', $inv) }}">Contar aquí</a></li>
        @endforeach</ul>
    @endif
    <a class="btn btn-verde btn-bloque" href="{{ route('inventarios.create') }}" style="margin-top:.5rem"><x-icono n="mas"/>Nuevo inventario</a>
</div>
@endcan

<div class="alerta alerta-info"><x-icono n="info"/><div><strong>Modo consulta:</strong> identifica el medicamento y muestra sus lotes y existencias registradas. No contabiliza cajas.</div></div>

<div class="grid-2">
    <div>
        <div class="escaner pausado" id="escaner">
            <video id="video" playsinline muted></video>
            <div class="guia"></div>
            <div class="inicio" id="escanerInicio"><div><x-icono n="camara" clase="icono-lg"/><p>Apunte al código de barras de la caja.</p>
                <button class="btn btn-verde btn-grande" id="btnIniciar" type="button"><x-icono n="play"/>Activar cámara</button></div></div>
            <div class="mensaje" id="escanerMensaje">Cámara detenida</div>
        </div>
        <div class="controles-escaner">
            <button class="btn btn-claro" id="btnPausa" type="button" disabled><x-icono n="pausa"/><span>Pausar</span></button>
        </div>
        <form id="formManual" class="buscador" autocomplete="off">
            <input class="input mono" id="codigoManual" inputmode="numeric" maxlength="48" placeholder="Escribir código" aria-label="Código de barras">
            <button class="btn btn-claro" type="submit"><x-icono n="buscar"/>Consultar</button>
        </form>
    </div>
    <div class="resultado" id="resultado"><div class="vacio" style="padding:1rem"><x-icono n="escanear"/><div>Escanee un código para ver la información del medicamento.</div></div></div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/zxing.min.js') }}"></script>
<script src="{{ asset('js/scan-filter.js') }}"></script>
<script src="{{ asset('js/barcode.js') }}"></script>
<script>
(function () {
    const cfg = @json($config), url = @json(route('escaner.consultar')), registrar = @json(route('medicamentos.create'));
    const $ = id => document.getElementById(id), esc = APP.escapar;
    const filtro = new ScanFilter({ pausaMs: cfg.pausa });
    let activa = false;

    async function consultar(codigo, formato) {
        $('resultado').className = 'resultado'; $('resultado').innerHTML = '<span class="spinner"></span> Consultando…';
        try {
            const r = await APP.json(url, { method: 'POST', body: { codigo, formato } });
            if (r.resultado === 'encontrado') {
                Barcode.feedback('ok', cfg);
                const p = r.producto, hoy = new Date().toISOString().slice(0, 10);
                $('resultado').className = 'resultado ok';
                $('resultado').innerHTML = `<div class="nombre">${esc(p.nombre)}</div><div class="mono texto-sec">${esc(r.codigo)}</div>
                    <dl class="dl" style="margin:.6rem 0"><dt>Concentración</dt><dd>${esc(p.concentracion)}</dd><dt>Forma</dt><dd>${esc(p.forma_farmaceutica)}</dd>
                    <dt>Presentación</dt><dd>${esc(p.presentacion)}</dd><dt>Unidades por caja</dt><dd>${p.unidades_por_caja}</dd></dl>
                    <h3>Lotes</h3>${r.lotes.length ? '<ul class="lista">' + r.lotes.map(l => `<li><div class="cuerpo"><strong class="mono">${esc(l.numero)}</strong><small>Vence ${esc(l.vencimiento)}</small></div>
                    ${l.vencimiento < hoy ? '<span class="badge badge-rojo">Vencido</span>' : ''}<span>${APP.numero(l.stock)} u.</span></li>`).join('') + '</ul>' : '<p class="texto-sec">Sin lotes registrados.</p>'}
                    <a class="btn btn-claro btn-bloque" href="${esc(p.url)}">Ver ficha completa</a>`;
            } else if (r.resultado === 'desconocido') {
                Barcode.feedback('error', cfg);
                $('resultado').className = 'resultado error';
                $('resultado').innerHTML = `<div class="nombre">Medicamento no registrado</div><p>El código <strong class="mono">${esc(r.codigo)}</strong> no está en el catálogo.</p>` +
                    (r.puede_registrar ? `<a class="btn btn-verde btn-bloque" href="${registrar}?codigo=${encodeURIComponent(r.codigo)}">Registrar medicamento</a>` : '<p>Informe al administrador para registrarlo.</p>');
            } else {
                Barcode.feedback('error', cfg);
                $('resultado').className = 'resultado error'; $('resultado').innerHTML = `<div class="nombre">Código inválido</div><p>${esc(r.mensaje)}</p>`;
            }
        } catch (e) {
            $('resultado').className = 'resultado error';
            $('resultado').innerHTML = `<div class="nombre">No se pudo consultar</div><p>${navigator.onLine ? esc(e.message) : 'Sin conexión a internet.'}</p>`;
        }
    }
    const escaner = new Barcode.Escaner($('video'), {
        alLeer: (t, f) => { const c = filtro.leer(Barcode.normalizar(t)); if (c) consultar(c, f); },
        alEstado: t => $('escanerMensaje').textContent = t,
    });
    async function iniciar() {
        Barcode.desbloquearAudio();
        try { await escaner.iniciar(); activa = true; $('escanerInicio').classList.add('oculto'); $('escaner').classList.remove('pausado'); $('btnPausa').disabled = false; $('btnPausa').querySelector('span').textContent = 'Pausar'; }
        catch (e) { $('escanerInicio').innerHTML = `<div><p>${esc(Barcode.mensajeErrorCamara(e))}</p></div>`; }
    }
    $('btnIniciar').onclick = iniciar;
    $('btnPausa').onclick = () => { if (activa) { escaner.detener(); activa = false; $('escaner').classList.add('pausado'); $('btnPausa').querySelector('span').textContent = 'Reanudar'; } else iniciar(); };
    $('formManual').onsubmit = e => { e.preventDefault(); const c = Barcode.normalizar($('codigoManual').value); if (c) consultar(c, /^\d+$/.test(c) ? null : 'CODE_128'); };
})();
</script>
@endpush
