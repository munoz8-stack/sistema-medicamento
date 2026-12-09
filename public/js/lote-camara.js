/* =====================================================================
   Leer con la cámara el número de lote y las fechas impresas en la caja.
   - Texto impreso (LOTE / VCTO / FAB): OCR con Tesseract.js, en el propio celular.
   - Código cuadrado GS1 DataMatrix (si la caja lo trae): lectura exacta.
   Nada se guarda solo: los datos leídos se muestran para que el usuario
   los confirme y luego se copian a los campos del formulario.

   Uso: <button type="button" data-leer-lote data-lote="idInput" data-vence="idInput" data-fab="idInput">
   Eventos en document: 'lotecamara:abrir' y 'lotecamara:cerrar' (para liberar otra cámara).
   ===================================================================== */
(function () {
    'use strict';
    const botones = () => document.querySelectorAll('[data-leer-lote]');
    if (!botones().length) return;

    const BASE = new URL('../', document.currentScript.src).href; // .../public/
    const $ = id => document.getElementById(id);
    const esc = APP.escapar;
    const espera = ms => new Promise(r => setTimeout(r, ms));
    const fechaVista = f => f ? f.split('-').reverse().join('/') : '';

    document.body.insertAdjacentHTML('beforeend', `
      <div class="modal" id="modalLoteCamara" role="dialog" aria-modal="true" aria-labelledby="tituloLoteCam">
        <div class="modal-caja">
          <div class="modal-cabecera"><h2 id="tituloLoteCam">Leer lote y vencimiento</h2>
            <button class="btn-icono" type="button" data-cerrar aria-label="Cerrar">✕</button></div>
          <div class="escaner escaner-texto" id="lcVisor"><video id="lcVideo" playsinline muted></video><div class="guia"></div>
            <div class="mensaje" id="lcMensaje">Iniciando cámara…</div></div>
          <div class="controles-escaner">
            <button class="btn btn-claro oculto" type="button" id="lcZoom">Zoom 1x</button>
            <button class="btn btn-claro oculto" type="button" id="lcLuz">Linterna</button>
          </div>
          <p class="texto-sec" style="margin:0">Encuadre el texto <strong>LOTE</strong> y <strong>VCTO / VENC</strong> dentro del recuadro,
            de cerca, con buena luz y sin reflejos. Si la caja tiene un código cuadrado (DataMatrix) también se lee.</p>
          <dl class="lc-datos">
            <dt>Lote</dt><dd id="lcLote">—</dd>
            <dt>Vencimiento</dt><dd id="lcVence">—</dd>
            <dt>Fabricación</dt><dd id="lcFab">—</dd>
          </dl>
          <div class="ayuda" id="lcAvisos"></div>
          <details class="lc-texto"><summary>Texto reconocido</summary><pre id="lcTexto"></pre></details>
          <div class="error-campo oculto" id="lcError" role="alert"></div>
          <div class="grupo-btn" style="margin-top:.75rem">
            <button class="btn btn-verde btn-bloque" type="button" id="lcUsar" disabled>Usar estos datos</button>
            <button class="btn btn-claro oculto" type="button" id="lcOtraVez">Leer otra vez</button>
            <button class="btn btn-claro" type="button" data-cerrar>Cancelar</button>
          </div>
        </div>
      </div>`);
    const modal = $('modalLoteCamara'), video = $('lcVideo');

    let destino = null, abierto = false, leyendo = false, detenido = false;
    let escaner = null, worker = null, preparando = null;
    let actual = { lote: null, vencimiento: null, fabricacion: null, avisos: [] };
    let conteos = {}, intento = 0, inicioLectura = 0;

    /* ---------- OCR (Tesseract.js, todo en el dispositivo) ---------- */
    function prepararOCR() {
        if (worker) return Promise.resolve(worker);
        if (preparando) return preparando;
        mensaje('Preparando lector de texto (la primera vez descarga unos 7 MB)…');
        preparando = new Promise((ok, mal) => {
            const s = document.createElement('script');
            s.src = BASE + 'vendor/ocr/tesseract.min.js';
            s.onload = ok; s.onerror = () => mal(new Error('No se pudo cargar el lector de texto. Revise la conexión.'));
            if (window.Tesseract) ok(); else document.head.appendChild(s);
        }).then(() => Tesseract.createWorker('eng', 1 /* LSTM */, {
            workerPath: BASE + 'vendor/ocr/worker.min.js',
            corePath: BASE + 'vendor/ocr/core',
            langPath: BASE + 'vendor/ocr/lang',
            workerBlobURL: false,
        })).then(async w => {
            await w.setParameters({
                tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789.:/-°º# ',
                preserve_interword_spaces: '1',
                user_defined_dpi: '300',
            });
            return (worker = w);
        }).catch(e => { preparando = null; throw e; });
        return preparando;
    }

    /*
     * Variantes de preprocesado que se alternan: [ancho de la imagen, desenfoque, modo de página].
     * Reducir y suavizar une los puntos del texto de impresora de inyección; la imagen grande sirve para texto nítido.
     */
    const VARIANTES = [[1400, 0, '6'], [480, 1, '6'], [560, 2, '6'], [840, 3, '6'], [1400, 0, '11']];
    const CONFIANZA_MIN = 70;

    /** Recorta la zona del recuadro, la pasa a grises y estira el contraste. */
    const lienzo = document.createElement('canvas');
    function imagenRecuadro([ancho, desenfoque]) {
        const vw = video.videoWidth, vh = video.videoHeight;
        const sx = vw * 0.06, sy = vh * 0.2, sw = vw * 0.88, sh = vh * 0.6;
        const escala = Math.min(2, ancho / sw);
        lienzo.width = Math.round(sw * escala); lienzo.height = Math.round(sh * escala);
        const ctx = lienzo.getContext('2d', { willReadFrequently: true });
        ctx.filter = desenfoque ? `grayscale(1) blur(${desenfoque}px)` : 'grayscale(1)';
        ctx.drawImage(video, sx, sy, sw, sh, 0, 0, lienzo.width, lienzo.height);
        ctx.filter = 'none';
        const img = ctx.getImageData(0, 0, lienzo.width, lienzo.height), d = img.data;
        const hist = new Uint32Array(256);
        for (let i = 0; i < d.length; i += 4) { const g = (d[i] * 3 + d[i + 1] * 6 + d[i + 2]) / 10 | 0; d[i] = g; hist[g]++; }
        // percentiles 2 % y 98 %
        const total = d.length / 4; let acu = 0, bajo = 0, alto = 255;
        for (let g = 0; g < 256; g++) { acu += hist[g]; if (acu < total * 0.02) bajo = g; if (acu <= total * 0.98) alto = g; }
        const rango = Math.max(30, alto - bajo);
        for (let i = 0; i < d.length; i += 4) { const g = Math.max(0, Math.min(255, (d[i] - bajo) * 255 / rango)); d[i] = d[i + 1] = d[i + 2] = g; }
        ctx.putImageData(img, 0, 0);
        return lienzo;
    }

    async function cicloOCR() {
        if (leyendo) return;
        leyendo = true;
        try {
            await prepararOCR();
            while (abierto && !detenido) {
                if (video.readyState < 2 || !video.videoWidth) { await espera(200); continue; }
                const n = intento++ % VARIANTES.length, variante = VARIANTES[n];
                await worker.setParameters({ tessedit_pageseg_mode: variante[2] });
                const { data } = await worker.recognize(imagenRecuadro(variante), {}, { text: true, blocks: true });
                if (!abierto || detenido) break;
                const palabras = (data.blocks || []).flatMap(b => b.paragraphs).flatMap(p => p.lines).flatMap(l => l.words)
                    .map(w => ({ texto: w.text, confianza: w.confidence }));
                procesarTexto(data.text || '', palabras, n);
                await espera(120);
            }
        } catch (e) {
            if (abierto) mostrarError(e.message || 'No se pudo usar el lector de texto.');
        } finally { leyendo = false; }
    }

    /**
     * Un dato se acepta solo si se lee IGUAL en dos variantes de imagen distintas y con confianza
     * suficiente: los errores del OCR casi nunca se repiten idénticos entre variantes.
     */
    function procesarTexto(texto, palabras, variante) {
        $('lcTexto').textContent = texto.trim() || '(sin texto)';
        const r = LoteOCR.analizar(texto);
        let nuevo = false;
        for (const campo of ['lote', 'vencimiento', 'fabricacion']) {
            const v = r[campo]; if (!v || actual[campo]) continue;
            if (LoteOCR.confianza(r.fuentes[campo], palabras) < CONFIANZA_MIN) continue;
            const k = campo + '=' + v; (conteos[k] = conteos[k] || new Set()).add(variante);
            if (conteos[k].size >= 2) { actual[campo] = v; nuevo = true; }
        }
        if (nuevo) { actual.avisos = r.avisos; mostrarDatos(); }
        if (actual.lote && actual.vencimiento) terminar('Lectura completa: revise que coincida con la caja.');
        else {
            const falta = actual.lote ? 'el vencimiento' : (actual.vencimiento ? 'el lote' : 'el texto');
            mensaje(Date.now() - inicioLectura > 15000
                ? `No se logra leer ${falta} con seguridad. Acerque la caja, use la linterna, o escríbalo a mano.`
                : (actual.lote || actual.vencimiento ? `Falta leer ${falta}… acerque ese texto al recuadro.` : 'Leyendo texto…'));
        }
    }

    /* ---------- DataMatrix GS1 ---------- */
    function alLeerGS1(texto) {
        const r = LoteOCR.gs1(texto);
        if (!r || !(r.lote || r.vencimiento)) return;
        actual = { lote: r.lote || actual.lote, vencimiento: r.vencimiento || actual.vencimiento, fabricacion: r.fabricacion || actual.fabricacion, avisos: ['Datos leídos del código DataMatrix GS1.'] };
        mostrarDatos();
        if (actual.lote && actual.vencimiento) terminar('Código DataMatrix leído.');
    }

    /* ---------- Interfaz ---------- */
    function mensaje(t) { $('lcMensaje').textContent = t; }
    function mostrarError(t) { $('lcError').textContent = t; $('lcError').classList.remove('oculto'); }
    function mostrarDatos() {
        $('lcLote').innerHTML = actual.lote ? `<span class="mono">${esc(actual.lote)}</span>` : '—';
        $('lcVence').textContent = actual.vencimiento ? fechaVista(actual.vencimiento) : '—';
        $('lcFab').textContent = actual.fabricacion ? fechaVista(actual.fabricacion) : '—';
        $('lcAvisos').textContent = (actual.avisos || []).join(' ');
        $('lcUsar').disabled = !(actual.lote || actual.vencimiento);
    }
    function terminar(texto) {
        if (detenido) return;
        detenido = true;
        if (escaner) escaner.activo = false;
        Barcode.feedback('ok');
        $('lcVisor').classList.add('flash-ok');
        mensaje(texto);
        $('lcOtraVez').classList.remove('oculto');
    }
    function reiniciarLectura() {
        actual = { lote: null, vencimiento: null, fabricacion: null, avisos: [] }; conteos = {}; inicioLectura = Date.now();
        detenido = false; mostrarDatos(); $('lcTexto').textContent = '';
        $('lcVisor').classList.remove('flash-ok'); $('lcOtraVez').classList.add('oculto'); $('lcError').classList.add('oculto');
    }

    async function abrir(boton) {
        destino = boton;
        reiniciarLectura();
        abierto = true;
        modal.classList.add('abierto');
        document.dispatchEvent(new CustomEvent('lotecamara:abrir'));
        Barcode.desbloquearAudio();
        if (!Barcode.Escaner.soportado()) {
            mostrarError(window.isSecureContext ? 'Este navegador no permite usar la cámara.' : 'La cámara requiere HTTPS. Escriba el lote y la fecha a mano.');
            return;
        }
        escaner = escaner || new Barcode.Escaner(video, { alLeer: alLeerGS1, alEstado: mensaje, tipo: 'gs1' });
        try {
            await espera(150); // deja liberar la cámara del escáner principal
            await escaner.iniciar();
            setTimeout(() => {
                $('lcZoom').classList.toggle('oculto', !escaner.tieneZoom());
                $('lcLuz').classList.toggle('oculto', !escaner.tieneLinterna());
            }, 600);
            cicloOCR();
        } catch (e) { mostrarError(Barcode.mensajeErrorCamara(e)); }
    }

    function cerrar() {
        if (!abierto) return;
        abierto = false;
        if (escaner) { escaner.detener(); escaner.zoom = 1; $('lcZoom').textContent = 'Zoom 1x'; $('lcLuz').classList.remove('btn-amarillo'); }
        modal.classList.remove('abierto');
        document.dispatchEvent(new CustomEvent('lotecamara:cerrar'));
    }

    function poner(id, valor) {
        const input = id && $(id);
        if (!input || !valor) return;
        input.value = valor;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        input.classList.add('leido-camara');
    }

    $('lcUsar').addEventListener('click', () => {
        poner(destino.dataset.lote, actual.lote);
        poner(destino.dataset.vence, actual.vencimiento);
        poner(destino.dataset.fab, actual.fabricacion);
        cerrar();
        APP.toast('Datos copiados. Verifique que coincidan con la caja antes de guardar.', 'ok');
    });
    $('lcOtraVez').addEventListener('click', () => {
        reiniciarLectura();
        if (escaner && escaner.pista()) { escaner.activo = true; escaner.bucle(); }
        cicloOCR();
    });
    $('lcZoom').addEventListener('click', async e => { e.target.textContent = 'Zoom ' + (await escaner.alternarZoom()) + 'x'; });
    $('lcLuz').addEventListener('click', async e => { e.target.classList.toggle('btn-amarillo', await escaner.alternarLinterna()); });
    modal.addEventListener('click', e => { if (e.target.closest('[data-cerrar]') || e.target === modal) cerrar(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && abierto) cerrar(); });
    document.addEventListener('visibilitychange', () => { if (document.hidden) cerrar(); });

    document.addEventListener('click', e => { const b = e.target.closest('[data-leer-lote]'); if (b) { e.preventDefault(); abrir(b); } });
})();
