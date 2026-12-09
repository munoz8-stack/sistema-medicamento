/* =====================================================================
   Escanear un código de barras para llenar un campo de formulario.
   Uso: <button type="button" data-escanear-en="idDelInput">…</button>
   Opcional en el input: data-verificar="URL" → consulta si el código ya existe.
   ===================================================================== */
(function () {
    'use strict';
    const botones = document.querySelectorAll('[data-escanear-en]');
    if (!botones.length) return;
    const esc = APP.escapar;

    // Diálogo único reutilizable
    document.body.insertAdjacentHTML('beforeend', `
      <div class="modal" id="modalEscanearCampo" role="dialog" aria-modal="true" aria-labelledby="tituloEscCampo">
        <div class="modal-caja">
          <div class="modal-cabecera"><h2 id="tituloEscCampo">Escanear código de barras</h2>
            <button class="btn-icono" type="button" data-cerrar aria-label="Cerrar">✕</button></div>
          <div class="escaner" id="escCampoVisor"><video id="escCampoVideo" playsinline muted></video><div class="guia"></div>
            <div class="mensaje" id="escCampoMensaje">Iniciando cámara…</div></div>
          <div class="controles-escaner">
            <button class="btn btn-claro oculto" type="button" id="escCampoZoom">Zoom 1x</button>
            <button class="btn btn-claro oculto" type="button" id="escCampoLuz">Linterna</button>
          </div>
          <p class="texto-sec" style="margin:0">Ponga el código dentro del recuadro a unos 15–20 cm. Si se ve borroso, aleje la caja y use el zoom.</p>
          <div class="error-campo oculto" id="escCampoError" role="alert"></div>
          <button class="btn btn-claro btn-bloque" type="button" data-cerrar style="margin-top:.75rem">Cancelar</button>
        </div>
      </div>`);
    const modal = document.getElementById('modalEscanearCampo');
    const error = document.getElementById('escCampoError');
    let escaner = null, destino = null, filtro = null;

    function mostrarError(t) { error.textContent = t; error.classList.remove('oculto'); }

    function cerrar() {
        if (escaner) { escaner.detener(); escaner.zoom = 1; document.getElementById('escCampoZoom').textContent = 'Zoom 1x'; }
        modal.classList.remove('abierto');
    }
    modal.addEventListener('click', e => { if (e.target.closest('[data-cerrar]') || e.target === modal) cerrar(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('abierto')) cerrar(); });

    async function abrir(input) {
        destino = input;
        error.classList.add('oculto');
        modal.classList.add('abierto');
        Barcode.desbloquearAudio();
        if (!Barcode.Escaner.soportado()) {
            mostrarError(window.isSecureContext ? 'Este navegador no permite usar la cámara.' : 'La cámara requiere HTTPS. Abra el sistema con https:// o escriba el código.');
            return;
        }
        // 2 lecturas iguales + dígito de control válido
        filtro = new ScanFilter({ confirmaciones: 2, pausaMs: 1500 });
        escaner = escaner || new Barcode.Escaner(document.getElementById('escCampoVideo'), {
            alLeer: alLeer,
            alEstado: t => document.getElementById('escCampoMensaje').textContent = t,
        });
        try {
            await escaner.iniciar();
            setTimeout(() => {
                document.getElementById('escCampoZoom').classList.toggle('oculto', !escaner.tieneZoom());
                document.getElementById('escCampoLuz').classList.toggle('oculto', !escaner.tieneLinterna());
            }, 600);
        } catch (e) { mostrarError(Barcode.mensajeErrorCamara(e)); }
    }

    function alLeer(texto, formato) {
        const codigo = filtro.leer(Barcode.normalizar(texto));
        if (!codigo) return;
        const v = Barcode.validar(codigo, formato);
        if (!v.valido) { Barcode.feedback('error'); mostrarError(`Lectura no válida (${codigo}): ${v.mensaje}`); return; }
        Barcode.feedback('ok');
        destino.value = v.codigo;
        destino.dispatchEvent(new Event('input', { bubbles: true }));
        destino.dispatchEvent(new Event('change', { bubbles: true }));
        cerrar();
        APP.toast('Código leído: ' + v.codigo, 'ok');
        destino.focus();
    }

    document.getElementById('escCampoZoom').addEventListener('click', async e => { e.target.textContent = 'Zoom ' + (await escaner.alternarZoom()) + 'x'; });
    document.getElementById('escCampoLuz').addEventListener('click', async e => { e.target.classList.toggle('btn-amarillo', await escaner.alternarLinterna()); });

    botones.forEach(b => b.addEventListener('click', () => {
        const input = document.getElementById(b.dataset.escanearEn);
        if (input) abrir(input);
    }));

    /* ---------- Verificación inmediata: ¿el código ya está registrado? ---------- */
    document.querySelectorAll('input[data-verificar]').forEach(input => {
        const aviso = document.createElement('div');
        aviso.className = 'ayuda';
        input.closest('.campo, form').appendChild(aviso);
        let ultimo = '';
        async function verificar() {
            const codigo = Barcode.normalizar(input.value);
            if (codigo === ultimo) return;
            ultimo = codigo;
            aviso.innerHTML = ''; input.classList.remove('invalido');
            if (!codigo) return;
            const v = Barcode.validar(codigo, /^\d+$/.test(codigo) ? null : 'CODE_128');
            if (!v.valido) { aviso.innerHTML = `<span class="error-campo">${esc(v.mensaje)}</span>`; input.classList.add('invalido'); return; }
            if (!navigator.onLine) return;
            try {
                const r = await APP.json(input.dataset.verificar, { method: 'POST', body: { codigo } });
                if (r.resultado === 'encontrado') {
                    input.classList.add('invalido');
                    aviso.innerHTML = `<span class="error-campo">Este código ya está registrado: <a href="${esc(r.producto.url)}">${esc(r.producto.nombre)} — ${esc(r.producto.presentacion)}</a></span>`;
                } else if (r.resultado === 'desconocido') {
                    aviso.innerHTML = `<span style="color:var(--verde);font-weight:600">✔ Código ${esc(codigo)} (${esc(v.tipo)}) disponible</span>`;
                }
            } catch (e) { /* sin verificación: el servidor validará al guardar */ }
        }
        input.addEventListener('change', verificar);
        input.addEventListener('blur', verificar);
        if (input.value) verificar();
    });
})();
