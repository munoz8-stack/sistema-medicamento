/* =====================================================================
   Conteo físico desde el celular (cajas cerradas + cajas abiertas).

   Todas las acciones se convierten en "operaciones" con un uuid único que
   se guardan primero en IndexedDB (cola) y luego se envían al servidor.
   - Con conexión: se envían de inmediato.
   - Sin conexión: quedan en la cola y se envían al volver la conexión.
   El servidor ignora un uuid ya procesado, así que reenviar nunca duplica cajas.
   La pantalla muestra: estado confirmado por el servidor + operaciones pendientes.
   ===================================================================== */
(function () {
    'use strict';
    const C = window.CONTEO, APP = window.APP, $ = id => document.getElementById(id), esc = APP.escapar, num = APP.numero;

    const S = {
        servidor: { detalles: [], ultimos_escaneos: [] },
        catalogo: { codigos: {}, presentaciones: {} },
        cola: [],
        loteActivo: {},           // presentacion_id -> lote_id | 'sin'
        lecturas: [],             // historial visual de esta sesión
        sincronizando: false,
        ultimaSync: null,
        bloqueado: false,          // hay un diálogo abierto: no procesar lecturas
        pendienteLote: null,       // { modo, codigo, formato, presId, alElegir }
        tabActual: 'cerradas',
        camaraActiva: false,
    };
    const filtro = new ScanFilter({ confirmaciones: 2, pausaMs: C.config.pausa || 2000 });
    const claveEstado = 'estado:' + C.inventarioId, claveLotes = 'loteActivo:' + C.inventarioId + ':' + C.usuarioId;

    /* =================== Datos =================== */
    const pres = id => S.catalogo.presentaciones[id] || null;
    const clave = (presId, loteId) => presId + '|' + (loteId || 'x');
    function buscarCodigo(codigo) {
        for (const v of Barcode.variantes(codigo)) if (S.catalogo.codigos[v]) return S.catalogo.codigos[v];
        return null;
    }
    function lotesDe(presId) {
        const p = pres(presId); const lotes = p ? [...p.lotes] : [];
        // lotes que ya aparecen en el conteo aunque no estén "activos"
        S.servidor.detalles.filter(d => d.presentacion_id == presId && d.lote && !lotes.some(l => l.id === d.lote.id)).forEach(d => lotes.push(d.lote));
        return lotes;
    }
    function loteInfo(presId, loteId) { return loteId ? lotesDe(presId).find(l => l.id == loteId) || null : null; }
    function hoy() { const d = new Date(); return d.toISOString().slice(0, 10); }

    /** Vista = detalles confirmados por el servidor + operaciones pendientes aplicadas localmente. */
    function vista() {
        const m = new Map();
        S.servidor.detalles.forEach(d => m.set(d.clave, JSON.parse(JSON.stringify(d))));
        const asegurar = (presId, loteId) => {
            const k = clave(presId, loteId);
            if (!m.has(k)) {
                const p = pres(presId) || {};
                m.set(k, { id: null, clave: k, presentacion_id: Number(presId), lote_id: loteId || null, producto: p, lote: loteInfo(presId, loteId),
                    unidades_por_caja: p.unidades_por_caja || 0, cajas_cerradas: 0, unidades_abiertas: 0, total_unidades: 0, cajas_abiertas: [] });
            }
            return m.get(k);
        };
        const buscarCaja = uuid => { for (const d of m.values()) { const c = d.cajas_abiertas.find(x => x.uuid === uuid); if (c) return [d, c]; } return [null, null]; };

        for (const op of S.cola) {
            const md = op.meta || {};
            if (op.tipo === 'escaneo' && md.presId) asegurar(md.presId, md.loteId).cajas_cerradas += 1;
            else if (op.tipo === 'deshacer' && md.clave && m.has(md.clave)) { const d = m.get(md.clave); d.cajas_cerradas = Math.max(0, d.cajas_cerradas - (md.cantidad || 1)); }
            else if (op.tipo === 'corregir_cajas' && md.clave && m.has(md.clave)) m.get(md.clave).cajas_cerradas = op.datos.cajas;
            else if (op.tipo === 'caja_abierta') asegurar(op.datos.presentacion_id, op.datos.lote_id).cajas_abiertas.push({ uuid: op.uuid, identificador: op.datos.identificador || 'nueva', unidades: op.datos.unidades, pendiente: true });
            else if (op.tipo === 'caja_abierta_editar') { const [, c] = buscarCaja(op.datos.caja_uuid); if (c) { c.unidades = op.datos.unidades; if (op.datos.identificador) c.identificador = op.datos.identificador; c.pendiente = true; } }
            else if (op.tipo === 'caja_abierta_eliminar') { const [d, c] = buscarCaja(op.datos.caja_uuid); if (d) d.cajas_abiertas = d.cajas_abiertas.filter(x => x !== c); }
        }
        for (const d of m.values()) {
            d.unidades_abiertas = d.cajas_abiertas.reduce((s, c) => s + Number(c.unidades), 0);
            d.total_unidades = d.cajas_cerradas * d.unidades_por_caja + d.unidades_abiertas;   // TOTAL = cerradas × u/caja + abiertas
        }
        return [...m.values()].filter(d => d.cajas_cerradas > 0 || d.cajas_abiertas.length > 0)
            .sort((a, b) => (a.producto.nombre || '').localeCompare(b.producto.nombre || '') || String(a.lote?.vencimiento || '').localeCompare(String(b.lote?.vencimiento || '')));
    }

    /* =================== Cola de operaciones =================== */
    let secuencia = Date.now() * 1000;
    async function encolar(tipo, datos, meta = {}) {
        const op = { uuid: APP.uuid(), tipo, datos, meta, inventarioId: C.inventarioId, usuarioId: C.usuarioId,
            seq: ++secuencia, offline: !navigator.onLine, creada_en: new Date().toISOString() };
        await APP.db.encolar(op);
        S.cola.push(op);
        render();
        sincronizar();
        return op;
    }
    async function recargarCola() { S.cola = await APP.db.cola(C.inventarioId, C.usuarioId); }

    async function sincronizar() {
        if (S.sincronizando || !navigator.onLine) { renderSync(); return; }
        await recargarCola();
        if (!S.cola.length) { renderSync(); return; }
        S.sincronizando = true; renderSync();
        const lote = S.cola.slice(0, 50);
        try {
            const r = await APP.json(C.urls.sync, { method: 'POST', body: { operaciones: lote.map(o => ({ uuid: o.uuid, tipo: o.tipo, datos: o.datos, offline: o.offline, creada_en: o.creada_en })) } });
            for (const res of r.resultados) {
                const op = lote.find(o => o.uuid === res.uuid);
                await APP.db.quitar(res.uuid);
                if (op) procesarRespuesta(op, res);
            }
            S.servidor = r.estado; S.ultimaSync = new Date();
            await APP.db.guardar(claveEstado, S.servidor);
            await recargarCola();
            S.sincronizando = false;
            render();
            if (!r.estado.inventario.editable) {
                APP.toast('El inventario ya no está en proceso. No se pueden registrar más conteos.', 'error', 6000);
                detenerCamara();
            }
            if (S.cola.length) setTimeout(sincronizar, 50);
        } catch (e) {
            S.sincronizando = false;
            if (e.status === 401) APP.toast('Su sesión expiró. Inicie sesión de nuevo: los registros siguen guardados en el celular.', 'error', 8000);
            else if (e.status === 403) APP.toast('No tiene permiso para registrar en este inventario.', 'error', 6000);
            else if (e.status === 422) APP.toast('Datos no válidos: ' + (e.message || ''), 'error', 6000);
            // error de red: las operaciones quedan en cola como "offline"
            for (const o of lote) if (!o.offline) { o.offline = true; await APP.db.actualizar(o); }
            renderSync();
        }
    }

    /** Reacciona a la respuesta del servidor para operaciones cuyo resultado se esperaba. */
    function procesarRespuesta(op, res) {
        if (res.duplicada) return;
        if (res.estado === 'rechazada' || res.estado === 'conflicto') {
            APP.toast(res.mensaje || 'Operación rechazada', 'error', 6000);
            agregarLectura('error', res.mensaje || 'Operación rechazada');
            return;
        }
        if (op.tipo === 'escaneo' && op.meta.verificar) {   // código no encontrado en el catálogo local: decide el servidor
            if (res.resultado === 'contado') {
                cargarCatalogo().then(() => { render(); mostrarContado(pres(res.producto.presentacion_id) || res.producto, res.detalle.lote_id, res.avisos || []); });
            } else if (res.resultado === 'desconocido') mostrarDesconocido(res.codigo);
            else if (res.resultado === 'invalido') mostrarInvalido(res.codigo, res.mensaje);
        } else if (op.tipo === 'escaneo' && res.resultado === 'desconocido') {
            APP.toast(`El código ${res.codigo} ya no está en el catálogo: no se contó.`, 'error', 6000);
        }
        (res.avisos || []).filter(a => !op.meta.avisosMostrados).forEach(a => APP.toast(a, 'aviso', 5000));
    }

    /* =================== Escaneo =================== */
    function alLeer(texto, formato) {
        if (S.bloqueado) return;
        const codigo = filtro.leer(Barcode.normalizar(texto));
        if (codigo) procesarCodigo(codigo, formato);
    }

    function procesarCodigo(codigo, formato) {
        const val = Barcode.validar(codigo, formato);
        if (!val.valido) {
            mostrarInvalido(codigo, val.mensaje);
            encolar('escaneo', { codigo, formato }, {});   // queda en el historial del servidor como inválido
            return;
        }
        const presId = buscarCodigo(val.codigo);
        if (!presId) {
            if (navigator.onLine) {
                // el catálogo local puede estar desactualizado: que decida el servidor
                encolar('escaneo', { codigo: val.codigo, formato }, { verificar: true });
                mostrarMensaje('aviso', 'Verificando código ' + val.codigo + '…');
            } else {
                mostrarDesconocido(val.codigo, true);
            }
            return;
        }
        elegirLote('escaneo', presId, loteId => registrarCaja(val.codigo, formato, presId, loteId));
    }

    /**
     * Resuelve el lote sin adivinar: lote ya elegido para esta presentación, lote único,
     * sin lotes registrados → "sin lote"; con varios lotes pregunta al usuario.
     */
    function elegirLote(modo, presId, alElegir, forzarDialogo = false) {
        const lotes = lotesDe(presId);
        const activo = S.loteActivo[presId];
        if (!forzarDialogo) {
            if (activo === 'sin') return alElegir(null);
            if (activo && lotes.some(l => l.id == activo)) return alElegir(Number(activo));
            if (lotes.length === 0) return alElegir(null);
            if (lotes.length === 1) return alElegir(lotes[0].id);
        }
        S.pendienteLote = { modo, presId, alElegir };
        abrirDialogoLote(presId);
    }

    async function registrarCaja(codigo, formato, presId, loteId) {
        await encolar('escaneo', loteId ? { codigo, formato, lote_id: loteId } : { codigo, formato, sin_lote: true }, { presId, loteId, avisosMostrados: true });
        mostrarContado(pres(presId), loteId, []);
    }

    function deshacer() {
        // 1) si la última lectura aún no se envió, basta con quitarla de la cola
        const pendiente = [...S.cola].reverse().find(o => (o.tipo === 'escaneo' && o.meta.presId) || o.tipo === 'deshacer');
        if (pendiente && pendiente.tipo === 'escaneo') {
            APP.db.quitar(pendiente.uuid).then(recargarCola).then(() => { render(); APP.toast('Se deshizo la última lectura', 'ok'); agregarLectura('aviso', 'Lectura deshecha'); });
            return;
        }
        // 2) si no, deshacer el último escaneo confirmado por el servidor que no tenga ya un "deshacer" pendiente
        const yaDeshechos = new Set(S.cola.filter(o => o.tipo === 'deshacer').map(o => o.datos.escaneo_uuid));
        const ultimo = (S.servidor.ultimos_escaneos || []).find(e => !yaDeshechos.has(e.uuid));
        if (!ultimo) { APP.toast('No hay lecturas para deshacer', 'aviso'); return; }
        const det = S.servidor.detalles.find(d => d.id === ultimo.inventario_detalle_id);
        encolar('deshacer', { escaneo_uuid: ultimo.uuid }, { clave: det ? det.clave : null, cantidad: ultimo.cantidad });
        APP.toast('Se deshizo la última lectura', 'ok');
        agregarLectura('aviso', 'Lectura deshecha' + (det ? ': ' + det.producto.nombre : ''));
    }

    /* =================== Resultados en pantalla =================== */
    let ultimoMostrado = null;
    function destello(tipo) {
        const e = $('escaner'); e.classList.remove('flash-ok', 'flash-error'); void e.offsetWidth;
        e.classList.add(tipo === 'ok' ? 'flash-ok' : 'flash-error'); setTimeout(() => e.classList.remove('flash-ok', 'flash-error'), 450);
    }
    function agregarLectura(tipo, texto) {
        S.lecturas.unshift({ tipo, texto, hora: new Date().toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) });
        S.lecturas = S.lecturas.slice(0, 10);
        renderLecturas();
    }
    function mostrarMensaje(tipo, texto) {
        ultimoMostrado = null;   // el mensaje reemplaza a la última tarjeta: render() no debe sobrescribirlo
        $('loteActivoCaja').classList.add('oculto');
        $('resultado').className = 'resultado ' + (tipo === 'error' ? 'error' : tipo === 'aviso' ? 'aviso' : 'ok');
        $('resultado').innerHTML = `<div class="nombre">${esc(texto)}</div>`;
    }
    function mostrarContado(p, loteId, avisos) {
        if (!p) return;
        const lote = loteInfo(p.presentacion_id, loteId);
        const vencido = lote && lote.vencimiento < hoy();
        const tipo = vencido ? 'aviso' : 'ok';
        Barcode.feedback(tipo, C.config); destello('ok');
        ultimoMostrado = { presId: p.presentacion_id, loteId, codigo: p.codigo || null };
        if (vencido) avisos = [...avisos, `El lote ${lote.numero} está VENCIDO (${lote.vencimiento}). Sepárelo.`];
        if (!lote) avisos = [...avisos, 'Contabilizado sin lote.'];
        renderResultado(avisos);
        agregarLectura(tipo, `+1 caja · ${p.nombre}${lote ? ' · L. ' + lote.numero : ''}`);
    }
    function renderResultado(avisos = []) {
        if (!ultimoMostrado) return;
        const p = pres(ultimoMostrado.presId) || {}, lote = loteInfo(ultimoMostrado.presId, ultimoMostrado.loteId);
        const d = vista().find(x => x.clave === clave(ultimoMostrado.presId, ultimoMostrado.loteId)) || { cajas_cerradas: 0, unidades_abiertas: 0, total_unidades: 0 };
        const codigo = Object.keys(S.catalogo.codigos).find(k => S.catalogo.codigos[k] == ultimoMostrado.presId) || '—';
        $('resultado').className = 'resultado ' + (avisos.length ? 'aviso' : 'ok');
        $('resultado').innerHTML = `
            <div style="display:flex;justify-content:space-between;gap:.5rem;align-items:flex-start">
              <div><div class="nombre">${esc(p.nombre)}</div><div class="texto-sec mono">${esc(codigo)}</div></div>
              <span class="badge badge-verde">✔ Contada</span></div>
            <dl class="dl" style="margin-top:.6rem;font-size:.9rem">
              <dt>Concentración</dt><dd>${esc(p.concentracion)}</dd>
              <dt>Forma</dt><dd>${esc(p.forma_farmaceutica)}</dd>
              <dt>Presentación</dt><dd>${esc(p.presentacion)}</dd>
              <dt>Unidades por caja</dt><dd>${num(p.unidades_por_caja)}</dd>
              <dt>Lote</dt><dd>${lote ? esc(lote.numero) + ' · vence ' + esc(lote.vencimiento) : '<span class="badge badge-amarillo">Sin lote</span>'}</dd>
            </dl>
            ${avisos.map(a => `<div class="alerta alerta-aviso" style="margin:.6rem 0 0;padding:.5rem .7rem"><span>⚠</span><div>${esc(a)}</div></div>`).join('')}
            <div class="contador">
              <div><strong>${num(d.cajas_cerradas)}</strong><span>Cajas cerradas</span></div>
              <div><strong>${num(d.unidades_abiertas)}</strong><span>Unid. abiertas</span></div>
              <div class="total"><strong>${num(d.total_unidades)}</strong><span>Total unidades</span></div>
            </div>
            <div class="grupo-btn" style="margin-top:.75rem">
              <button class="btn btn-sm btn-claro" type="button" id="btnMasUna">+1 caja igual</button>
              <button class="btn btn-sm btn-claro" type="button" id="btnAbiertaDe">Registrar caja abierta</button>
            </div>`;
        $('btnMasUna').onclick = () => { const u = ultimoMostrado; registrarCaja(codigo !== '—' ? codigo : 'MANUAL', 'MANUAL', u.presId, u.loteId); };
        $('btnAbiertaDe').onclick = () => { cambiarTab('abiertas'); $('abiertaPresentacion').value = ultimoMostrado.presId; cargarLotesAbierta(ultimoMostrado.loteId); };
        renderLoteActivo();
    }
    function mostrarDesconocido(codigo, offline = false) {
        Barcode.feedback('error', C.config); destello('error');
        mostrarMensaje('error', 'Código no registrado: ' + codigo);
        agregarLectura('error', `No registrado · ${codigo}`);
        $('descCodigo').textContent = codigo + (offline ? ' (sin conexión: no se pudo verificar)' : '');
        const a = $('descRegistrar');
        if (a) a.href = C.urls.registrarMed + '?codigo=' + encodeURIComponent(codigo) + '&volver=' + encodeURIComponent(C.urls.volver);
        S.bloqueado = true; APP.modal.abrir('modalDesconocido');
    }
    function mostrarInvalido(codigo, mensaje) {
        Barcode.feedback('error', C.config); destello('error');
        mostrarMensaje('error', 'Código inválido: ' + (mensaje || codigo));
        agregarLectura('error', `Inválido · ${codigo}`);
    }

    function renderLecturas() {
        $('ultimas').innerHTML = S.lecturas.length ? S.lecturas.map(l =>
            `<li><span class="semaforo ${l.tipo === 'ok' ? 'verde' : l.tipo === 'aviso' ? 'amarillo' : 'rojo'}"></span><div class="cuerpo">${esc(l.texto)}</div><small>${l.hora}</small></li>`).join('')
            : '<li class="texto-sec">Sin lecturas todavía.</li>';
    }
    function renderLoteActivo() {
        const u = ultimoMostrado, caja = $('loteActivoCaja');
        if (!u || lotesDe(u.presId).length < 2) { caja.classList.add('oculto'); return; }
        const l = loteInfo(u.presId, u.loteId);
        $('loteActivoTexto').textContent = (pres(u.presId) || {}).nombre + ' — ' + (l ? l.numero + ' (vence ' + l.vencimiento + ')' : 'Sin lote');
        caja.classList.remove('oculto');
    }

    function renderSync() {
        const n = S.cola.length, barra = $('barraSync');
        barra.classList.toggle('pendiente', n > 0);
        let t;
        if (S.sincronizando) t = `Sincronizando ${n} operación(es)…`;
        else if (n > 0) t = navigator.onLine ? `${n} operación(es) pendientes de enviar` : `Sin conexión · ${n} operación(es) guardadas en el celular`;
        else t = 'Todo sincronizado' + (S.ultimaSync ? ' · ' + S.ultimaSync.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' }) : '');
        $('textoSync').textContent = t;
        $('btnSync').disabled = S.sincronizando || !navigator.onLine || n === 0;
    }

    function render() {
        const v = vista();
        $('cuentaRenglones').textContent = v.length;
        renderSync(); renderResumen(v); renderListaAbiertas(v);
        if (ultimoMostrado) renderResultado();
    }

    function renderResumen(v) {
        if (!v.length) { $('resumen').innerHTML = '<div class="card vacio">Aún no hay medicamentos contabilizados.</div>'; return; }
        const total = v.reduce((s, d) => s + d.total_unidades, 0);
        $('resumen').innerHTML = `<p><strong>${v.length}</strong> renglón(es) · <strong>${num(total)}</strong> unidades contadas</p>` + v.map(d => {
            const pendiente = !d.id;
            return `<div class="item-conteo" data-clave="${esc(d.clave)}">
              <div style="display:flex;justify-content:space-between;gap:.5rem"><div><strong>${esc(d.producto.nombre)}</strong><br>
                <small>${esc(d.producto.presentacion)} · Lote: ${d.lote ? esc(d.lote.numero) + ' (vence ' + esc(d.lote.vencimiento) + ')' : 'sin lote'}</small></div>
                ${pendiente ? '<span class="badge badge-amarillo">Pendiente</span>' : ''}</div>
              <div style="display:flex;align-items:center;gap:.6rem;margin-top:.5rem;flex-wrap:wrap">
                <span class="texto-sec">Cajas cerradas:</span>
                <span class="stepper"><button type="button" data-paso="-1" aria-label="Restar caja" ${pendiente ? 'disabled' : ''}>−</button>
                  <input type="number" min="0" value="${d.cajas_cerradas}" aria-label="Cajas cerradas" ${pendiente ? 'disabled' : ''}>
                  <button type="button" data-paso="1" aria-label="Sumar caja" ${pendiente ? 'disabled' : ''}>+</button></span>
              </div>
              ${d.cajas_abiertas.length ? '<div style="margin-top:.4rem;font-size:.88rem">Cajas abiertas: ' + d.cajas_abiertas.map(c => `${esc(c.identificador)}: ${num(c.unidades)}`).join(' · ') + '</div>' : ''}
              <div class="formula">(${num(d.cajas_cerradas)} × ${num(d.unidades_por_caja)}) + ${num(d.unidades_abiertas)} = <strong>${num(d.total_unidades)}</strong> unidades</div>
            </div>`;
        }).join('');
    }

    let temporizadorCorreccion = {};
    $('resumen') && $('resumen').addEventListener('click', e => {
        const b = e.target.closest('[data-paso]'); if (!b) return;
        const inp = b.parentElement.querySelector('input'); inp.value = Math.max(0, Number(inp.value) + Number(b.dataset.paso));
        programarCorreccion(b.closest('.item-conteo').dataset.clave, inp.value);
    });
    $('resumen') && $('resumen').addEventListener('change', e => {
        if (e.target.matches('.stepper input')) programarCorreccion(e.target.closest('.item-conteo').dataset.clave, e.target.value);
    });
    function programarCorreccion(k, valor) {
        clearTimeout(temporizadorCorreccion[k]);
        temporizadorCorreccion[k] = setTimeout(() => {
            const d = S.servidor.detalles.find(x => x.clave === k);
            const cajas = parseInt(valor, 10);
            if (!d || isNaN(cajas) || cajas < 0) { APP.toast('Cantidad no válida', 'error'); render(); return; }
            if (vista().find(x => x.clave === k)?.cajas_cerradas === cajas) return;
            encolar('corregir_cajas', { detalle_id: d.id, cajas, motivo: 'Corrección manual en el resumen' }, { clave: k });
            APP.toast('Cajas corregidas', 'ok');
        }, 700);
    }

    /* =================== Cajas abiertas =================== */
    const selPres = $('abiertaPresentacion'), selLote = $('abiertaLote');
    $('buscaPres').addEventListener('input', e => {
        const t = e.target.value.toLowerCase();
        [...selPres.options].forEach(o => { if (o.value) o.hidden = !o.textContent.toLowerCase().includes(t); });
        const primera = [...selPres.options].find(o => o.value && !o.hidden);
        if (primera && t) { selPres.value = primera.value; cargarLotesAbierta(); }
    });
    selPres.addEventListener('change', () => cargarLotesAbierta());
    function cargarLotesAbierta(preferido) {
        const presId = selPres.value;
        const p = pres(presId);
        $('abiertaCapacidad').textContent = p ? `Capacidad de la presentación: ${p.unidades_por_caja} ${p.unidad_medida || 'unidades'}` : '';
        $('abiertaUnidades').max = p ? p.unidades_por_caja : '';
        const lotes = presId ? lotesDe(presId) : [];
        const elegido = preferido !== undefined ? preferido : S.loteActivo[presId];
        selLote.innerHTML = (lotes.length ? '' : '<option value="">— No hay lotes registrados —</option>') +
            lotes.map(l => `<option value="${l.id}">${esc(l.numero)} · vence ${esc(l.vencimiento)}${l.vencido ? ' (VENCIDO)' : ''}</option>`).join('') +
            '<option value="sin">Sin lote / no legible</option>' + (C.puedeCrearLote ? '<option value="nuevo">+ Registrar lote nuevo…</option>' : '');
        if (elegido && [...selLote.options].some(o => o.value == elegido)) selLote.value = elegido;
        else if (lotes.length === 0) selLote.value = 'sin';
        renderListaAbiertas(vista());
    }
    selLote.addEventListener('change', () => {
        if (selLote.value === 'nuevo') {
            S.pendienteLote = { modo: 'abierta', presId: selPres.value, alElegir: id => cargarLotesAbierta(id || 'sin') };
            abrirDialogoLote(selPres.value, true);
        }
    });
    $('formAbierta').addEventListener('submit', async e => {
        e.preventDefault();
        const err = $('abiertaError'); err.classList.add('oculto');
        const p = pres(selPres.value), unidades = Number($('abiertaUnidades').value);
        let msg = null;
        if (!p) msg = 'Seleccione el medicamento y su presentación.';
        else if (!selLote.value || selLote.value === 'nuevo') msg = 'Seleccione el lote de la caja.';
        else if (!Number.isInteger(unidades) || unidades < 1) msg = 'Ingrese las unidades restantes (número entero mayor a cero).';
        else if (unidades > p.unidades_por_caja) msg = `No puede superar la capacidad de la caja (${p.unidades_por_caja}).`;
        if (msg) { err.textContent = msg; err.classList.remove('oculto'); return; }
        const datos = { presentacion_id: p.presentacion_id, unidades };
        if (selLote.value === 'sin') datos.sin_lote = true; else datos.lote_id = Number(selLote.value);
        const id = $('abiertaId').value.trim(); if (id) datos.identificador = id;
        await encolar('caja_abierta', datos, {});
        Barcode.feedback('ok', C.config);
        APP.toast(`Caja abierta registrada: ${unidades} unidades`, 'ok');
        $('abiertaUnidades').value = ''; $('abiertaId').value = ''; $('abiertaUnidades').focus();
    });
    function renderListaAbiertas(v) {
        const presId = selPres.value;
        if (!presId) return;
        const filas = v.filter(d => d.presentacion_id == presId && d.cajas_abiertas.length);
        if (!filas.length) { $('listaAbiertas').innerHTML = '<p class="texto-sec">Este medicamento no tiene cajas abiertas registradas.</p>'; return; }
        $('listaAbiertas').innerHTML = filas.map(d => `<h3 style="margin-top:.5rem">Lote ${d.lote ? esc(d.lote.numero) : '(sin lote)'} · <span class="texto-sec">${num(d.unidades_abiertas)} u.</span></h3>
            <ul class="lista">${d.cajas_abiertas.map(c => `<li><div class="cuerpo"><strong>${esc(c.identificador)}</strong><small>${num(c.unidades)} unidades${c.pendiente ? ' · pendiente' : ''}</small></div>
              <button class="btn btn-sm btn-claro" type="button" data-editar="${esc(c.uuid)}" data-unidades="${c.unidades}" data-ident="${esc(c.identificador)}" data-max="${d.unidades_por_caja}">Editar</button></li>`).join('')}</ul>`).join('');
    }
    $('listaAbiertas').addEventListener('click', e => {
        const b = e.target.closest('[data-editar]'); if (!b) return;
        const f = $('formEditarCaja');
        f.caja_uuid.value = b.dataset.editar; f.unidades.value = b.dataset.unidades; f.unidades.max = b.dataset.max;
        f.identificador.value = b.dataset.ident === 'nueva' ? '' : b.dataset.ident;
        $('editCajaError').classList.add('oculto');
        APP.modal.abrir('modalEditarCaja');
    });
    $('formEditarCaja').addEventListener('submit', async e => {
        e.preventDefault();
        const f = e.target, unidades = Number(f.unidades.value), max = Number(f.unidades.max);
        if (!Number.isInteger(unidades) || unidades < 1 || unidades > max) {
            $('editCajaError').textContent = `Ingrese un entero entre 1 y ${max}.`; $('editCajaError').classList.remove('oculto'); return;
        }
        const uuid = f.caja_uuid.value, ident = f.identificador.value.trim();
        const creacion = S.cola.find(o => o.uuid === uuid);
        if (creacion) { creacion.datos.unidades = unidades; if (ident) creacion.datos.identificador = ident; await APP.db.actualizar(creacion); render(); sincronizar(); }
        else await encolar('caja_abierta_editar', { caja_uuid: uuid, unidades, identificador: ident || undefined });
        APP.modal.cerrar('modalEditarCaja'); APP.toast('Caja abierta actualizada', 'ok');
    });
    $('btnEliminarCaja').addEventListener('click', async () => {
        if (!confirm('¿Eliminar esta caja abierta?')) return;
        const uuid = $('formEditarCaja').caja_uuid.value;
        const creacion = S.cola.find(o => o.uuid === uuid);
        if (creacion) { await APP.db.quitar(uuid); await recargarCola(); render(); }
        else await encolar('caja_abierta_eliminar', { caja_uuid: uuid });
        APP.modal.cerrar('modalEditarCaja'); APP.toast('Caja abierta eliminada', 'ok');
    });

    /* =================== Diálogo de lote =================== */
    function abrirDialogoLote(presId, soloNuevo = false) {
        const p = pres(presId) || {};
        S.bloqueado = true;
        $('loteProducto').textContent = (p.nombre || '') + ' — ' + (p.presentacion || '');
        $('loteOpciones').innerHTML = soloNuevo ? '' : lotesDe(presId).map(l =>
            `<button type="button" class="lote-opcion" data-lote="${l.id}"><span class="mono" style="font-size:1.1rem;font-weight:700">${esc(l.numero)}</span>
             <span class="crece" style="flex:1">Vence ${esc(l.vencimiento)}</span>${l.vencido ? '<span class="badge badge-rojo">Vencido</span>' : ''}</button>`).join('');
        $('loteSin').classList.toggle('oculto', soloNuevo);
        const box = $('loteNuevoBox'); if (box) box.open = soloNuevo || lotesDe(presId).length === 0;
        const fe = $('loteNuevoError'); if (fe) fe.classList.add('oculto');
        APP.modal.abrir('modalLote');
    }
    function cerrarDialogoLote(loteId) {
        const pend = S.pendienteLote; S.pendienteLote = null;
        APP.modal.cerrar('modalLote'); S.bloqueado = false;
        if (!pend || loteId === undefined) return;
        if (pend.modo === 'escaneo') { S.loteActivo[pend.presId] = loteId || 'sin'; APP.db.guardar(claveLotes, S.loteActivo); }
        pend.alElegir(loteId);
    }
    $('loteOpciones').addEventListener('click', e => { const b = e.target.closest('[data-lote]'); if (b) cerrarDialogoLote(Number(b.dataset.lote)); });
    $('loteSin').addEventListener('click', () => cerrarDialogoLote(null));
    $('modalLote').addEventListener('click', e => {
        if (e.target.closest('[data-cerrar]') || e.target.id === 'modalLote') {
            if (S.pendienteLote && S.pendienteLote.modo === 'abierta') cargarLotesAbierta();
            S.pendienteLote = null; S.bloqueado = false;
            agregarLectura('aviso', 'Lectura cancelada: no se eligió lote');
        }
    });
    const formLote = $('formLoteNuevo');
    if (formLote) formLote.addEventListener('submit', async e => {
        e.preventDefault();
        const err = $('loteNuevoError'); err.classList.add('oculto');
        if (!navigator.onLine) { err.textContent = 'Registrar un lote requiere conexión. Elija "Sin lote" y corrija luego.'; err.classList.remove('oculto'); return; }
        const datos = Object.fromEntries(new FormData(formLote)); datos.presentacion_id = S.pendienteLote.presId;
        if (!datos.numero_lote || !datos.fecha_vencimiento) { err.textContent = 'Ingrese el número de lote y la fecha de vencimiento.'; err.classList.remove('oculto'); return; }
        try {
            const r = await APP.json(C.urls.lotes, { method: 'POST', body: datos });
            const p = pres(datos.presentacion_id); if (p) p.lotes.push(r.lote);
            await APP.db.guardar('catalogo', S.catalogo);
            formLote.reset(); APP.toast('Lote ' + r.lote.numero + ' registrado', 'ok');
            cerrarDialogoLote(r.lote.id);
        } catch (ex) {
            const errores = ex.datos && ex.datos.errors ? Object.values(ex.datos.errors).flat().join(' ') : ex.message;
            err.textContent = errores; err.classList.remove('oculto');
        }
    });
    $('btnCambiarLote').addEventListener('click', () => {
        if (!ultimoMostrado) return;
        const presId = ultimoMostrado.presId;
        S.pendienteLote = { modo: 'escaneo', presId, alElegir: id => { ultimoMostrado.loteId = id; renderResultado(); APP.toast('Las próximas cajas se contarán en el lote elegido', 'ok'); } };
        abrirDialogoLote(presId);
    });
    $('modalDesconocido').addEventListener('click', e => { if (e.target.closest('[data-cerrar]') || e.target.id === 'modalDesconocido') S.bloqueado = false; });

    /* =================== Cámara =================== */
    const escaner = new Barcode.Escaner($('video'), { alLeer, alEstado: t => $('escanerMensaje').textContent = t });
    async function iniciarCamara() {
        Barcode.desbloquearAudio();
        $('btnIniciar').disabled = true;
        try {
            await escaner.iniciar();
            S.camaraActiva = true; filtro.reiniciar();
            $('escanerInicio').classList.add('oculto'); $('escaner').classList.remove('pausado');
            $('btnPausa').disabled = false; $('btnPausa').querySelector('span').textContent = 'Pausar';
            setTimeout(() => { $('btnLinterna').disabled = !escaner.tieneLinterna(); $('btnZoom').disabled = !escaner.tieneZoom(); }, 800);
        } catch (e) {
            $('escanerInicio').innerHTML = `<div><p>${esc(Barcode.mensajeErrorCamara(e))}</p><p class="texto-sec">Puede escribir el código manualmente debajo.</p>
                <button class="btn btn-claro" type="button" onclick="location.reload()">Reintentar</button></div>`;
        } finally { $('btnIniciar') && ($('btnIniciar').disabled = false); }
    }
    function detenerCamara() {
        escaner.detener(); S.camaraActiva = false;
        $('escaner').classList.add('pausado'); $('btnPausa').querySelector('span').textContent = 'Reanudar'; $('btnLinterna').disabled = true;
        $('btnZoom').disabled = true; escaner.zoom = 1; $('btnZoom').textContent = 'Zoom 1x';
    }
    $('btnIniciar').addEventListener('click', iniciarCamara);
    $('btnPausa').addEventListener('click', () => S.camaraActiva ? detenerCamara() : iniciarCamara());
    $('btnLinterna').addEventListener('click', async () => { const on = await escaner.alternarLinterna(); $('btnLinterna').classList.toggle('btn-amarillo', on); });
    $('btnZoom').addEventListener('click', async () => { $('btnZoom').textContent = 'Zoom ' + (await escaner.alternarZoom()) + 'x'; });
    // La lectura de lote/vencimiento usa la misma cámara: se libera mientras está abierta
    document.addEventListener('lotecamara:abrir', () => { if (S.camaraActiva) { detenerCamara(); S.reanudarTrasLote = true; } });
    document.addEventListener('lotecamara:cerrar', () => { if (S.reanudarTrasLote) { S.reanudarTrasLote = false; iniciarCamara(); } });
    $('btnDeshacer').addEventListener('click', deshacer);
    $('formManual').addEventListener('submit', e => {
        e.preventDefault();
        const c = Barcode.normalizar($('codigoManual').value); if (!c) return;
        Barcode.desbloquearAudio(); $('codigoManual').value = '';
        procesarCodigo(c, /^\d+$/.test(c) ? null : 'CODE_128');
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && S.camaraActiva) { detenerCamara(); S.reanudar = true; }
        else if (!document.hidden) { sincronizar(); if (S.reanudar && S.tabActual === 'cerradas') { S.reanudar = false; iniciarCamara(); } }
    });

    /* =================== Pestañas =================== */
    function cambiarTab(t) {
        S.tabActual = t;
        document.querySelectorAll('.tab').forEach(b => { b.classList.toggle('activo', b.dataset.tab === t); b.setAttribute('aria-selected', b.dataset.tab === t); });
        document.querySelectorAll('.panel').forEach(p => p.classList.toggle('activo', p.id === 'panel-' + t));
        if (t !== 'cerradas' && S.camaraActiva) { detenerCamara(); S.reanudar = true; }
        else if (t === 'cerradas' && S.reanudar) { S.reanudar = false; iniciarCamara(); }
    }
    document.querySelectorAll('.tab').forEach(b => b.addEventListener('click', () => cambiarTab(b.dataset.tab)));

    /* =================== Carga inicial y sincronización =================== */
    async function cargarCatalogo() {
        try { S.catalogo = await APP.json(C.urls.catalogo); await APP.db.guardar('catalogo', S.catalogo); }
        catch (e) { S.catalogo = (await APP.db.leer('catalogo')) || S.catalogo; }
    }
    async function cargarEstado() {
        try { S.servidor = await APP.json(C.urls.estado); S.ultimaSync = new Date(); await APP.db.guardar(claveEstado, S.servidor); }
        catch (e) { S.servidor = (await APP.db.leer(claveEstado)) || S.servidor; }
    }
    $('btnSync').addEventListener('click', sincronizar);
    window.addEventListener('online', () => { sincronizar(); cargarCatalogo(); });
    window.addEventListener('offline', renderSync);
    setInterval(() => { if (S.cola.length) sincronizar(); }, 15000);

    (async function iniciar() {
        await Promise.all([cargarCatalogo(), cargarEstado()]);
        S.loteActivo = (await APP.db.leer(claveLotes)) || {};
        await recargarCola();
        render();
        if (S.servidor.inventario && !S.servidor.inventario.editable) APP.toast('Este inventario ya no está en proceso.', 'error', 6000);
        if (C.tabInicial !== 'cerradas') cambiarTab(C.tabInicial);
        if (!Barcode.Escaner.soportado()) $('escanerInicio').innerHTML = `<div><p>${window.isSecureContext ? 'Este navegador no permite usar la cámara.' : 'La cámara requiere conexión segura (HTTPS).'}</p><p>Use el registro manual del código debajo.</p></div>`;
        sincronizar();
    })();
})();
