/* =====================================================================
   Funciones generales: menú, red, avisos, confirmaciones, PWA y
   almacenamiento local (IndexedDB) para operaciones sin conexión.
   ===================================================================== */
(function () {
    'use strict';
    const APP = window.APP = window.APP || {};

    /* ---------- Identificadores únicos de operación ---------- */
    APP.uuid = function () {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        const b = crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
        const h = [...b].map(x => x.toString(16).padStart(2, '0')).join('');
        return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
    };

    /* ---------- IndexedDB: cola de operaciones y datos en caché ---------- */
    let dbPromesa = null;
    function abrir() {
        if (dbPromesa) return dbPromesa;
        dbPromesa = new Promise((ok, mal) => {
            const r = indexedDB.open('farmacia-inventario', 1);
            r.onupgradeneeded = () => {
                const db = r.result;
                const cola = db.createObjectStore('cola', { keyPath: 'uuid' });
                cola.createIndex('inventario', 'inventarioId');
                db.createObjectStore('kv', { keyPath: 'k' });
            };
            r.onsuccess = () => ok(r.result);
            r.onerror = () => mal(r.error);
        });
        return dbPromesa;
    }
    function tx(store, modo, fn) {
        return abrir().then(db => new Promise((ok, mal) => {
            const t = db.transaction(store, modo);
            const res = fn(t.objectStore(store));
            t.oncomplete = () => ok(res && 'result' in res ? res.result : res);
            t.onerror = () => mal(t.error);
        }));
    }
    APP.db = {
        guardar: (k, v) => tx('kv', 'readwrite', s => s.put({ k, v, t: Date.now() })),
        leer: k => tx('kv', 'readonly', s => s.get(k)).then(r => r ? r.v : null),
        encolar: op => tx('cola', 'readwrite', s => s.put(op)),
        quitar: uuid => tx('cola', 'readwrite', s => s.delete(uuid)),
        actualizar: op => tx('cola', 'readwrite', s => s.put(op)),
        /** Operaciones pendientes de un inventario y usuario, en el orden en que se crearon. */
        cola: (inventarioId, usuarioId) => tx('cola', 'readonly', s => s.index('inventario').getAll(inventarioId))
            .then(ops => (ops || []).filter(o => o.usuarioId === usuarioId).sort((a, b) => a.seq - b.seq)),
    };

    /* ---------- Peticiones con CSRF (reintenta una vez si el token expiró) ---------- */
    const csrfInicial = APP.csrf;
    APP.csrf = () => (document.querySelector('meta[name=csrf-token]') || {}).content || csrfInicial || '';
    APP.json = async function (url, opciones = {}, reintento = true) {
        const r = await fetch(url, {
            method: opciones.method || 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': APP.csrf() },
            body: opciones.body ? JSON.stringify(opciones.body) : undefined,
            cache: 'no-store',
        });
        if (r.status === 419 && reintento) {         // token vencido: obtener uno nuevo de una página fresca
            await APP.renovarCsrf();
            return APP.json(url, opciones, false);
        }
        const datos = await r.json().catch(() => ({}));
        if (!r.ok) { const e = new Error(datos.message || `Error ${r.status}`); e.status = r.status; e.datos = datos; throw e; }
        return datos;
    };
    APP.renovarCsrf = async function () {
        const html = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(r => r.text());
        const m = html.match(/name="csrf-token" content="([^"]+)"/);
        if (m) document.querySelector('meta[name=csrf-token]').content = m[1];
    };

    /* ---------- Avisos (toasts) ---------- */
    APP.toast = function (mensaje, tipo = '', ms = 3500) {
        const c = document.getElementById('toasts'); if (!c) return;
        const t = document.createElement('div');
        t.className = 'toast ' + tipo; t.setAttribute('role', tipo === 'error' ? 'alert' : 'status');
        t.textContent = mensaje;
        c.appendChild(t);
        setTimeout(() => t.remove(), ms);
    };
    APP.escapar = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    APP.numero = n => Number(n || 0).toLocaleString('es-PE');

    /* ---------- Menú lateral ---------- */
    const sidebar = document.getElementById('sidebar'), velo = document.getElementById('velo');
    const abrirMenu = a => { if (!sidebar) return; sidebar.classList.toggle('abierto', a); velo.classList.toggle('oculto', !a); };
    ['btnMenu', 'btnMenu2'].forEach(id => { const b = document.getElementById(id); if (b) b.addEventListener('click', () => abrirMenu(true)); });
    if (velo) velo.addEventListener('click', () => abrirMenu(false));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') abrirMenu(false); });

    /* ---------- Estado de la conexión ---------- */
    const pill = document.getElementById('estadoRed');
    function red() {
        if (!pill) return;
        pill.textContent = navigator.onLine ? 'En línea' : 'Sin conexión';
        pill.classList.toggle('offline', !navigator.onLine);
    }
    window.addEventListener('online', () => { red(); APP.toast('Conexión restablecida', 'ok'); });
    window.addEventListener('offline', () => { red(); APP.toast('Sin conexión: los registros se guardarán en el celular', 'aviso', 5000); });
    red();

    /* ---------- Formularios: confirmación e indicador de carga ---------- */
    const barra = document.getElementById('barraCarga');
    document.addEventListener('submit', e => {
        const f = e.target;
        if (f.dataset.js || e.defaultPrevented) return; // formularios manejados por JavaScript
        if (f.dataset.confirmar && !confirm(f.dataset.confirmar)) { e.preventDefault(); return; }
        const b = f.querySelector('button[type=submit]');
        if (b && !b.disabled) { setTimeout(() => { b.disabled = true; }, 0); b.insertAdjacentHTML('afterbegin', '<span class="spinner"></span>'); }
        if (barra) barra.classList.add('activa');
    });
    document.addEventListener('click', e => {
        const a = e.target.closest('a[href]');
        if (a && barra && !a.target && !a.hasAttribute('download') && a.origin === location.origin && !e.ctrlKey && !e.metaKey
            && !/\/reportes\/generar.*formato=(pdf|excel)/.test(a.href)) barra.classList.add('activa');
    });
    window.addEventListener('pageshow', () => barra && barra.classList.remove('activa'));

    /* ---------- Finalizar inventario: bloquear si hay operaciones sin sincronizar ---------- */
    document.querySelectorAll('form.js-finalizar').forEach(async f => {
        const pendientes = (await APP.db.cola(Number(f.dataset.inventario), APP.usuario)).length;
        f.querySelector('input[name=pendientes]').value = pendientes;
        if (pendientes > 0) {
            f.querySelector('.js-aviso-pendientes').classList.remove('oculto');
            f.querySelector('button[type=submit]').disabled = true;
        }
    });

    /* ---------- Cerrar sesión: avisar de pendientes y limpiar páginas en caché ---------- */
    const salir = document.getElementById('formSalir');
    if (salir) salir.addEventListener('submit', async e => {
        if (salir.dataset.ok) return;
        e.preventDefault();
        const todas = await tx('cola', 'readonly', s => s.getAll()).catch(() => []);
        const mias = (todas || []).filter(o => o.usuarioId === APP.usuario).length;
        if (mias && !confirm(`Tiene ${mias} operación(es) sin sincronizar. Se conservarán en este celular y se enviarán cuando vuelva a ingresar. ¿Cerrar sesión?`)) return;
        if ('caches' in window) await caches.delete('paginas-v1').catch(() => {});
        salir.dataset.ok = '1'; salir.submit();
    });

    /* ---------- PWA: service worker e instalación ---------- */
    if ('serviceWorker' in navigator && APP.swUrl) {
        window.addEventListener('load', () => navigator.serviceWorker.register(APP.swUrl).catch(() => {}));
    }
    let promptInstalar = null;
    const aviso = document.getElementById('avisoInstalar');
    window.addEventListener('beforeinstallprompt', e => {
        e.preventDefault(); promptInstalar = e;
        if (aviso && !localStorage.getItem('ocultarInstalar')) aviso.classList.add('visible');
    });
    const bi = document.getElementById('btnInstalar');
    if (bi) bi.addEventListener('click', async () => {
        if (!promptInstalar) return;
        promptInstalar.prompt();
        await promptInstalar.userChoice; promptInstalar = null; aviso.classList.remove('visible');
    });
    const bc = document.getElementById('btnCerrarInstalar');
    if (bc) bc.addEventListener('click', () => { aviso.classList.remove('visible'); localStorage.setItem('ocultarInstalar', '1'); });
    // iOS no dispara beforeinstallprompt: mostrar instrucción
    const esIOS = /iphone|ipad|ipod/i.test(navigator.userAgent), instalada = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
    if (esIOS && !instalada && aviso && !localStorage.getItem('ocultarInstalar')) {
        aviso.querySelector('.cuerpo').innerHTML = '<strong>Instale la aplicación</strong><br><small>En Safari toque <b>Compartir</b> y luego <b>Agregar a inicio</b>.</small>';
        document.getElementById('btnInstalar').classList.add('oculto');
        aviso.classList.add('visible');
    }

    /* ---------- Modales ---------- */
    APP.modal = {
        abrir(id) { const m = document.getElementById(id); m.classList.add('abierto'); const f = m.querySelector('input:not([type=hidden]),button'); if (f) setTimeout(() => f.focus(), 50); },
        cerrar(id) { document.getElementById(id).classList.remove('abierto'); },
    };
    document.addEventListener('click', e => {
        if (e.target.closest('[data-cerrar]')) e.target.closest('.modal').classList.remove('abierto');
        else if (e.target.classList.contains('modal')) e.target.classList.remove('abierto');
    });
})();
