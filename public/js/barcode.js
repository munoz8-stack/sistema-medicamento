/* =====================================================================
   Validación de códigos GS1, cámara con ZXing y confirmación sonora.
   ===================================================================== */
(function () {
    'use strict';

    const Barcode = window.Barcode = {};
    const LONGITUDES = { 8: 'EAN8', 12: 'UPCA', 13: 'EAN13', 14: 'GTIN14' };

    Barcode.normalizar = c => String(c || '').replace(/\s+/g, '');

    /** Misma regla que BarcodeService (PHP): dígito de control módulo 10. */
    Barcode.validar = function (codigo, formato) {
        codigo = Barcode.normalizar(codigo);
        if (!codigo) return { valido: false, mensaje: 'Código vacío.' };
        if (/^\d+$/.test(codigo)) {
            const tipo = LONGITUDES[codigo.length];
            if (!tipo) return { valido: false, codigo, mensaje: 'Longitud no válida: un GTIN/EAN tiene 8, 12, 13 o 14 dígitos.' };
            const d = codigo.split('').map(Number), control = d.pop();
            const suma = d.reverse().reduce((s, n, i) => s + n * (i % 2 === 0 ? 3 : 1), 0);
            if ((10 - (suma % 10)) % 10 !== control) return { valido: false, codigo, tipo, mensaje: 'Dígito de control incorrecto. Vuelva a escanear.' };
            return { valido: true, codigo, tipo };
        }
        if (/^CODE_?(128|39)$/i.test(formato || '') && /^[A-Za-z0-9\-./]{4,40}$/.test(codigo)) return { valido: true, codigo, tipo: 'CODE128' };
        return { valido: false, codigo, mensaje: 'Formato de código no reconocido.' };
    };

    Barcode.variantes = function (c) {
        const v = [c];
        if (/^\d{12}$/.test(c)) v.push('0' + c);
        if (/^0\d{12}$/.test(c)) v.push(c.slice(1));
        return v;
    };

    /* ---------- Sonido y vibración ---------- */
    let audio = null;
    function tono(frecuencias, duracion) {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            let t = audio.currentTime;
            frecuencias.forEach(f => {
                const o = audio.createOscillator(), g = audio.createGain();
                o.type = 'sine'; o.frequency.value = f; o.connect(g); g.connect(audio.destination);
                g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.35, t + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, t + duracion);
                o.start(t); o.stop(t + duracion + 0.02); t += duracion + 0.05;
            });
        } catch (e) { /* sin audio */ }
    }
    Barcode.feedback = function (tipo, cfg = {}) {
        if (cfg.sonido !== false) {
            if (tipo === 'ok') tono([1320], 0.12);
            else if (tipo === 'aviso') tono([880, 880], 0.1);
            else tono([300, 220], 0.18);
        }
        if (cfg.vibracion !== false && navigator.vibrate) navigator.vibrate(tipo === 'ok' ? 80 : [120, 60, 120]);
    };
    // Los navegadores exigen un gesto del usuario para habilitar audio
    Barcode.desbloquearAudio = () => { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) {} };

    /* ---------- Decodificación de una imagen (canvas) con ZXing ----------
     * Se analiza solo la franja central (donde está el recuadro guía), ampliada, y se prueban
     * dos binarizadores: Hybrid (buena iluminación) y GlobalHistogram (mejor con imágenes borrosas).
     */
    const lectoresZX = {};
    /** tipo '1d': códigos de barras lineales; 'gs1': DataMatrix/QR/GS1-128 (lote y vencimiento). */
    function lectorZXing(tipo = '1d') {
        if (lectoresZX[tipo]) return lectoresZX[tipo];
        const hints = new Map(), F = ZXing.BarcodeFormat;
        hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, tipo === 'gs1'
            ? [F.DATA_MATRIX, F.QR_CODE, F.CODE_128]
            : [F.EAN_13, F.EAN_8, F.UPC_A, F.UPC_E, F.CODE_128, F.ITF]);
        hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
        const lector = new ZXing.MultiFormatReader();
        lector.setHints(hints);
        return (lectoresZX[tipo] = lector);
    }
    /** Decodifica un canvas. binarizadores: 'G' (GlobalHistogram, mejor con desenfoque) y/o 'H' (Hybrid). */
    Barcode.decodificarCanvas = function (canvas, binarizadores = 'GH', tipo = '1d') {
        const fuente = new ZXing.HTMLCanvasElementLuminanceSource(canvas);
        for (const b of binarizadores) {
            try {
                const bin = b === 'G' ? new ZXing.GlobalHistogramBinarizer(fuente) : new ZXing.HybridBinarizer(fuente);
                const r = lectorZXing(tipo).decodeWithState(new ZXing.BinaryBitmap(bin));
                return { texto: r.getText(), formato: ZXing.BarcodeFormat[r.getBarcodeFormat()] };
            } catch (e) { /* no encontrado con este binarizador */ }
        }
        return null;
    };
    /**
     * Recorta la franja central (donde está el recuadro guía) y la dibuja con el ancho indicado.
     * Nunca se amplía: ampliar empeora la lectura de códigos borrosos; reducir la mejora.
     */
    Barcode.recortar = function (fuente, ancho, alto, canvas, anchoObjetivo = 1280) {
        const rx = 0.05, ry = 0.2;
        const sw = ancho * (1 - 2 * rx), sh = alto * (1 - 2 * ry);
        const escala = Math.min(1, anchoObjetivo / sw);
        canvas.width = Math.round(sw * escala); canvas.height = Math.round(sh * escala);
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(fuente, ancho * rx, alto * ry, sw, sh, 0, 0, canvas.width, canvas.height);
        return canvas;
    };
    /** Intentos que se alternan cuadro a cuadro: [ancho del recorte, binarizador]. */
    Barcode.INTENTOS = [[1280, 'G'], [960, 'G'], [640, 'G'], [1280, 'H'], [960, 'H']];
    /** Prueba todos los intentos sobre una imagen (para imágenes fijas y pruebas). */
    Barcode.decodificarImagen = function (fuente, ancho, alto, canvas = document.createElement('canvas')) {
        for (const [w, b] of Barcode.INTENTOS) {
            const r = Barcode.decodificarCanvas(Barcode.recortar(fuente, ancho, alto, canvas, w), b);
            if (r) return r;
        }
        return null;
    };

    const FORMATOS_NATIVOS = { ean_13: 'EAN_13', ean_8: 'EAN_8', upc_a: 'UPC_A', upc_e: 'UPC_E', code_128: 'CODE_128', itf: 'ITF', code_39: 'CODE_39' };
    const FORMATOS_GS1 = { data_matrix: 'DATA_MATRIX', qr_code: 'QR_CODE', code_128: 'CODE_128' };

    /* ---------- Cámara ----------
     * 1) Detector nativo del navegador (BarcodeDetector: Chrome/Android), muy robusto.
     * 2) Respaldo: ZXing sobre la zona central ampliada (iPhone y navegadores sin detector).
     */
    Barcode.Escaner = class {
        /** tipo: '1d' (código de barras del producto) o 'gs1' (DataMatrix con lote y vencimiento). */
        constructor(video, { alLeer, alEstado, tipo = '1d' }) {
            this.video = video; this.alLeer = alLeer; this.alEstado = alEstado || (() => {});
            this.tipo = tipo; this.formatos = tipo === 'gs1' ? FORMATOS_GS1 : FORMATOS_NATIVOS;
            this.activo = false; this.linterna = false; this.zoom = 1;
            this.canvas = document.createElement('canvas');
            this.detector = null; this.ciclo = null;
        }

        static soportado() {
            return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia) && window.isSecureContext;
        }

        async prepararDetectorNativo() {
            if (this.detector !== null || !('BarcodeDetector' in window)) return;
            try {
                const disponibles = await BarcodeDetector.getSupportedFormats();
                const usar = Object.keys(this.formatos).filter(f => disponibles.includes(f));
                this.detector = usar.includes(this.tipo === 'gs1' ? 'data_matrix' : 'ean_13') ? new BarcodeDetector({ formats: usar }) : false;
            } catch (e) { this.detector = false; }
        }

        async iniciar() {
            if (!Barcode.Escaner.soportado()) {
                throw new Error(window.isSecureContext ? 'Este navegador no permite usar la cámara.' : 'La cámara requiere HTTPS. Abra el sistema con https://');
            }
            this.alEstado('Solicitando permiso de cámara…');
            await this.prepararDetectorNativo();
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false,
            });
            this.video.srcObject = stream;
            this.video.setAttribute('playsinline', ''); this.video.muted = true;
            await this.video.play();
            const pista = this.pista();
            // enfoque continuo (si la cámara lo permite)
            try {
                const cap = pista.getCapabilities ? pista.getCapabilities() : {};
                if (cap.focusMode && cap.focusMode.includes('continuous')) await pista.applyConstraints({ advanced: [{ focusMode: 'continuous' }] });
            } catch (e) { /* sin control de enfoque */ }
            this.activo = true;
            if (this.tipo === '1d') this.alEstado(this.detector ? 'Buscando código de barras…' : 'Buscando código de barras (ZXing)…');
            this.bucle();
        }

        bucle() {
            const paso = async () => {
                if (!this.activo) return;
                const v = this.video;
                if (v.readyState >= 2 && v.videoWidth) {
                    try {
                        const r = this.detector ? await this.leerNativo(v) : this.leerZXing(v);
                        if (r && this.activo) this.alLeer(r.texto, r.formato);
                    } catch (e) { /* cuadro sin código */ }
                }
                // en modo gs1 el procesador se comparte con el OCR: menos frecuencia
                this.ciclo = setTimeout(paso, this.tipo === 'gs1' ? 300 : (this.detector ? 80 : 40));
            };
            paso();
        }

        async leerNativo(v) {
            const res = await this.detector.detect(v);
            if (res.length) return { texto: res[0].rawValue, formato: this.formatos[res[0].format] || res[0].format };
            // respaldo con ZXing cada 3 cuadros sin resultado (ahorra batería)
            this.fallos = (this.fallos || 0) + 1;
            return this.fallos % 3 === 0 ? this.leerZXing(v) : null;
        }

        /** Un intento por cuadro, rotando escala y binarizador: cada cuadro es rápido y se cubren todos los casos. */
        leerZXing(v) {
            if (this.tipo === 'gs1') {
                // zona central amplia: los DataMatrix son pequeños y pueden estar en cualquier parte
                const c = this.canvas, sw = v.videoWidth * 0.7, sh = v.videoHeight * 0.7, e = Math.min(1, 1000 / sw);
                c.width = Math.round(sw * e); c.height = Math.round(sh * e);
                c.getContext('2d', { willReadFrequently: true }).drawImage(v, v.videoWidth * 0.15, v.videoHeight * 0.15, sw, sh, 0, 0, c.width, c.height);
                return Barcode.decodificarCanvas(c, 'H', 'gs1');
            }
            const [w, b] = Barcode.INTENTOS[(this.intento = ((this.intento || 0) + 1) % Barcode.INTENTOS.length)];
            return Barcode.decodificarCanvas(Barcode.recortar(v, v.videoWidth, v.videoHeight, this.canvas, w), b);
        }

        detener() {
            this.activo = false; this.linterna = false;
            clearTimeout(this.ciclo);
            const s = this.video.srcObject;
            if (s) s.getTracks().forEach(t => t.stop());
            this.video.srcObject = null;
            this.alEstado('Cámara detenida');
        }

        pista() {
            const s = this.video.srcObject; return s ? s.getVideoTracks()[0] : null;
        }

        capacidades() {
            const p = this.pista(); return (p && p.getCapabilities) ? p.getCapabilities() : {};
        }

        tieneLinterna() { return !!this.capacidades().torch; }

        tieneZoom() { const z = this.capacidades().zoom; return !!(z && z.max > 1); }

        /** Alterna 1x → 2x → 3x (según el máximo): permite alejar la caja para que la cámara enfoque. */
        async alternarZoom() {
            const z = this.capacidades().zoom; if (!z) return 1;
            const niveles = [1, 2, 3].map(n => Math.max(z.min, Math.min(z.max, n))).filter((n, i, a) => a.indexOf(n) === i);
            const i = niveles.indexOf(this.zoom);
            this.zoom = niveles[(i + 1) % niveles.length];
            await this.pista().applyConstraints({ advanced: [{ zoom: this.zoom }] }).catch(() => {});
            return this.zoom;
        }

        async alternarLinterna() {
            const p = this.pista(); if (!p) return false;
            this.linterna = !this.linterna;
            await p.applyConstraints({ advanced: [{ torch: this.linterna }] }).catch(() => { this.linterna = false; });
            return this.linterna;
        }
    };

    Barcode.mensajeErrorCamara = function (e) {
        const n = e && e.name;
        if (n === 'NotAllowedError' || n === 'SecurityError') return 'Permiso de cámara denegado. Habilítelo en la configuración del navegador.';
        if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'No se encontró una cámara disponible.';
        if (n === 'NotReadableError') return 'La cámara está siendo usada por otra aplicación.';
        return (e && e.message) || 'No se pudo iniciar la cámara.';
    };
})();
