@extends('layouts.app')
@section('titulo', 'Conteo '.$inventario->codigo)
@section('contenido')
<div class="cabecera" style="margin-bottom:.6rem">
    <div><div class="migas"><a href="{{ route('inventarios.show', $inventario) }}">{{ $inventario->codigo }}</a> · Responsable: {{ $inventario->responsable->name }}</div>
        <h1>Conteo físico</h1></div>
    <div class="acciones"><a class="btn btn-claro btn-sm" href="{{ route('inventarios.show', $inventario) }}"><x-icono n="ojo" clase="icono-sm"/>Detalle / finalizar</a></div>
</div>

<div class="barra-sync" id="barraSync" role="status">
    <x-icono n="sync" clase="icono-sm"/>
    <span class="crece" id="textoSync">Cargando…</span>
    <button class="btn btn-sm btn-claro" id="btnSync" type="button">Sincronizar</button>
</div>

<div class="tabs" role="tablist">
    <button class="tab activo" role="tab" data-tab="cerradas" aria-selected="true"><x-icono n="caja" clase="icono-sm"/>Cajas cerradas</button>
    <button class="tab" role="tab" data-tab="abiertas"><x-icono n="caja-abierta" clase="icono-sm"/>Cajas abiertas</button>
    <button class="tab" role="tab" data-tab="resumen"><x-icono n="inventario" clase="icono-sm"/>Resumen <span class="badge badge-azul" id="cuentaRenglones">0</span></button>
</div>

{{-- ============ CAJAS CERRADAS (ESCÁNER) ============ --}}
<section class="panel activo" id="panel-cerradas" role="tabpanel">
    <div class="grid-2">
        <div>
            <div class="escaner pausado" id="escaner">
                <video id="video" playsinline muted></video>
                <div class="guia"></div>
                <div class="inicio" id="escanerInicio">
                    <div><x-icono n="camara" clase="icono-lg"/><p>Apunte la cámara al código de barras de cada caja cerrada.</p>
                        <button class="btn btn-verde btn-grande" id="btnIniciar" type="button"><x-icono n="play"/>Activar cámara</button></div>
                </div>
                <div class="mensaje" id="escanerMensaje">Cámara detenida</div>
            </div>
            <div class="controles-escaner">
                <button class="btn btn-claro" id="btnPausa" type="button" disabled><x-icono n="pausa"/><span>Pausar</span></button>
                <button class="btn btn-claro" id="btnLinterna" type="button" disabled><x-icono n="linterna"/>Linterna</button>
                <button class="btn btn-claro" id="btnZoom" type="button" disabled>Zoom 1x</button>
                <button class="btn btn-amarillo" id="btnDeshacer" type="button"><x-icono n="deshacer"/>Deshacer último</button>
            </div>
            <form id="formManual" class="buscador" autocomplete="off">
                <input class="input mono" id="codigoManual" inputmode="numeric" maxlength="48" placeholder="Escribir código si no se puede leer" aria-label="Código de barras manual">
                <button class="btn btn-claro" type="submit"><x-icono n="teclado"/>Registrar</button>
            </form>
        </div>

        <div>
            <div class="resultado" id="resultado">
                <div class="vacio" style="padding:1rem"><x-icono n="escanear"/><div>El resultado de cada lectura aparecerá aquí.</div></div>
            </div>
            <div id="loteActivoCaja" class="alerta alerta-info oculto"><x-icono n="lote"/><div class="crece" style="flex:1">Lote en conteo: <strong id="loteActivoTexto"></strong></div>
                <button class="btn btn-sm btn-claro" id="btnCambiarLote" type="button">Cambiar</button></div>
            <div class="card">
                <h3>Últimas lecturas</h3>
                <ul class="lista" id="ultimas"><li class="texto-sec">Sin lecturas todavía.</li></ul>
            </div>
        </div>
    </div>
</section>

{{-- ============ CAJAS ABIERTAS ============ --}}
<section class="panel" id="panel-abiertas" role="tabpanel">
    <div class="grid-2">
        <form class="card" id="formAbierta" autocomplete="off" novalidate>
            <h2>Registrar caja abierta</h2>
            <p class="texto-sec">Cuente las unidades que quedan en cada caja abierta y regístrelas una por una.</p>
            <div class="campo">
                <label for="buscaPres" class="req">Medicamento y presentación</label>
                <input class="input" id="buscaPres" type="search" placeholder="Buscar por nombre…" aria-label="Buscar medicamento" style="margin-bottom:.4rem">
                <select class="input" id="abiertaPresentacion" required>
                    <option value="">— Seleccione —</option>
                    @foreach ($presentaciones as $p)
                        <option value="{{ $p->id }}" data-upc="{{ $p->unidades_por_caja }}">{{ $p->medicamento->nombre_completo }} — {{ $p->descripcion }}</option>
                    @endforeach
                </select>
                <div class="ayuda" id="abiertaCapacidad"></div>
            </div>
            <div class="campo">
                <label for="abiertaLote" class="req">Lote de esta caja</label>
                <select class="input" id="abiertaLote"></select>
                <div class="ayuda">Cada caja abierta puede pertenecer a un lote distinto.</div>
            </div>
            <div class="fila-form">
                <div class="campo">
                    <label for="abiertaUnidades" class="req">Unidades restantes</label>
                    <input class="input input-grande" id="abiertaUnidades" type="number" min="1" step="1" inputmode="numeric" required>
                </div>
                <div class="campo">
                    <label for="abiertaId">Identificador de la caja</label>
                    <input class="input" id="abiertaId" maxlength="40" placeholder="Automático (CA-1, CA-2…)">
                </div>
            </div>
            <div class="error-campo oculto" id="abiertaError" role="alert"></div>
            <button class="btn btn-verde btn-grande btn-bloque" type="submit"><x-icono n="mas"/>Registrar caja abierta</button>
        </form>
        <div class="card">
            <h2>Cajas abiertas registradas</h2>
            <div id="listaAbiertas"><p class="texto-sec">Seleccione un medicamento para ver sus cajas abiertas.</p></div>
        </div>
    </div>
</section>

{{-- ============ RESUMEN ============ --}}
<section class="panel" id="panel-resumen" role="tabpanel">
    <div class="alerta alerta-info"><x-icono n="info"/><div><strong>Total = (cajas cerradas × unidades por caja) + unidades de cajas abiertas.</strong> Calculado por presentación y lote, sin mezclar lotes.</div></div>
    <div id="resumen"></div>
</section>

{{-- ============ MODALES ============ --}}
<div class="modal" id="modalLote" role="dialog" aria-modal="true" aria-labelledby="tituloLote">
    <div class="modal-caja">
        <div class="modal-cabecera"><h2 id="tituloLote">¿De qué lote es la caja?</h2><button class="btn-icono" data-cerrar aria-label="Cerrar"><x-icono n="cerrar"/></button></div>
        <p id="loteProducto" style="font-weight:600"></p>
        <div id="loteOpciones"></div>
        <button class="lote-opcion" type="button" id="loteSin"><x-icono n="alerta" style="color:var(--amarillo)"/><div><strong>Sin lote / no legible</strong><br><small>Se contará aparte como "sin lote".</small></div></button>
        @can('lotes.crear')
        <details id="loteNuevoBox"><summary class="btn btn-sm btn-texto"><x-icono n="mas" clase="icono-sm"/>Registrar un lote nuevo (requiere conexión)</summary>
            <form id="formLoteNuevo" style="margin-top:.6rem" novalidate>
                <button type="button" class="btn btn-claro btn-bloque btn-camara-lote" data-leer-lote data-lote="loteNuevoNumero" data-vence="loteNuevoVence" data-fab="loteNuevoFab">
                    <x-icono n="camara"/>Leer lote y vencimiento con la cámara</button>
                <div class="fila-form">
                    <div class="campo"><label class="req" for="loteNuevoNumero">Número de lote</label><input id="loteNuevoNumero" class="input mono" name="numero_lote" required maxlength="60" autocapitalize="characters"></div>
                    <div class="campo"><label class="req" for="loteNuevoVence">Vencimiento</label><input id="loteNuevoVence" class="input" type="date" name="fecha_vencimiento" required></div>
                </div>
                <div class="campo"><label for="loteNuevoFab">Fabricación (opcional)</label><input id="loteNuevoFab" class="input" type="date" name="fecha_fabricacion"></div>
                <div class="error-campo oculto" id="loteNuevoError"></div>
                <button class="btn btn-verde btn-bloque" type="submit">Guardar lote y usarlo</button>
            </form>
        </details>
        @endcan
    </div>
</div>

<div class="modal" id="modalDesconocido" role="dialog" aria-modal="true" aria-labelledby="tituloDesc">
    <div class="modal-caja">
        <div class="modal-cabecera"><h2 id="tituloDesc">Medicamento no registrado</h2><button class="btn-icono" data-cerrar aria-label="Cerrar"><x-icono n="cerrar"/></button></div>
        <div class="alerta alerta-aviso"><x-icono n="alerta"/><div>El código <strong class="mono" id="descCodigo"></strong> no está en el catálogo. No se contabilizó.
            El código de barras no contiene nombre, concentración ni lote: deben registrarse desde el envase.</div></div>
        @can('medicamentos.gestionar')
            <a class="btn btn-verde btn-grande btn-bloque" id="descRegistrar" href="#"><x-icono n="mas"/>Registrar este medicamento</a>
        @else
            <p>Aparte la caja e informe al administrador para que registre el producto.</p>
        @endcan
        <button class="btn btn-claro btn-bloque" data-cerrar style="margin-top:.5rem">Continuar escaneando</button>
    </div>
</div>

<div class="modal" id="modalEditarCaja" role="dialog" aria-modal="true" aria-labelledby="tituloEditCaja">
    <form class="modal-caja" id="formEditarCaja" novalidate>
        <div class="modal-cabecera"><h2 id="tituloEditCaja">Editar caja abierta</h2><button class="btn-icono" type="button" data-cerrar aria-label="Cerrar"><x-icono n="cerrar"/></button></div>
        <input type="hidden" name="caja_uuid">
        <div class="campo"><label>Identificador</label><input class="input" name="identificador" maxlength="40"></div>
        <div class="campo"><label class="req">Unidades restantes</label><input class="input input-grande" name="unidades" type="number" min="1" step="1" inputmode="numeric" required></div>
        <div class="error-campo oculto" id="editCajaError"></div>
        <div class="grupo-btn"><button class="btn btn-verde" type="submit">Guardar</button><button class="btn btn-rojo" type="button" id="btnEliminarCaja"><x-icono n="basura"/>Eliminar</button></div>
    </form>
</div>
@endsection

@push('scripts')
<script>
window.CONTEO = {
    inventarioId: {{ $inventario->id }},
    codigo: @json($inventario->codigo),
    usuarioId: {{ auth()->id() }},
    config: @json($config),
    puedeCrearLote: @json(auth()->user()->tienePermiso('lotes.crear')),
    puedeRegistrarMed: @json(auth()->user()->tienePermiso('medicamentos.gestionar')),
    tabInicial: @json(request('tab', 'cerradas')),
    urls: {
        estado: @json(route('inventarios.estado', $inventario)),
        sync: @json(route('inventarios.sync', $inventario)),
        catalogo: @json(route('api.catalogo')),
        lotes: @json(route('lotes.store')),
        registrarMed: @json(route('medicamentos.create')),
        volver: @json(route('inventarios.escanear', $inventario)),
    }
};
</script>
<script src="{{ asset('vendor/zxing.min.js') }}"></script>
<script src="{{ asset('js/scan-filter.js') }}?v={{ filemtime(public_path('js/scan-filter.js')) }}"></script>
<script src="{{ asset('js/barcode.js') }}?v={{ filemtime(public_path('js/barcode.js')) }}"></script>
<script src="{{ asset('js/conteo.js') }}?v={{ filemtime(public_path('js/conteo.js')) }}"></script>
@can('lotes.crear')
<script src="{{ asset('js/lote-ocr.js') }}?v={{ filemtime(public_path('js/lote-ocr.js')) }}"></script>
<script src="{{ asset('js/lote-camara.js') }}?v={{ filemtime(public_path('js/lote-camara.js')) }}"></script>
@endcan
@endpush
