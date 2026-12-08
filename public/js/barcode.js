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

    /* ---------- Cámara + ZXing ---------- */
    Barcode.Escaner = class {
        constructor(video, { alLeer, alEstado }) {
            this.video = video; this.alLeer = alLeer; this.alEstado = alEstado || (() => {});
            this.activo = false; this.linterna = false;
            const hints = new Map();
            const F = ZXing.BarcodeFormat;
            hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [F.EAN_13, F.EAN_8, F.UPC_A, F.UPC_E, F.CODE_128, F.ITF]);
            hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
            this.lector = new ZXing.BrowserMultiFormatReader(hints, 120);
        }

        static soportado() {
            return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia) && window.isSecureContext;
        }

        async iniciar() {
            if (!Barcode.Escaner.soportado()) {
                throw new Error(window.isSecureContext ? 'Este navegador no permite usar la cámara.' : 'La cámara requiere HTTPS. Abra el sistema con https://');
            }
            this.alEstado('Solicitando permiso de cámara…');
            const restricciones = { video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false };
            await this.lector.decodeFromConstraints(restricciones, this.video, (resultado) => {
                if (resultado) {
                    const formato = ZXing.BarcodeFormat[resultado.getBarcodeFormat()];
                    this.alLeer(resultado.getText(), formato);
                }
            });
            this.activo = true;
            this.alEstado('Buscando código de barras…');
        }

        detener() {
            try { this.lector.reset(); } catch (e) {}
            this.activo = false; this.linterna = false;
            this.alEstado('Cámara detenida');
        }

        pista() {
            const s = this.video.srcObject; return s ? s.getVideoTracks()[0] : null;
        }

        tieneLinterna() {
            const p = this.pista(); return !!(p && p.getCapabilities && p.getCapabilities().torch);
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
