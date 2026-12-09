/* =====================================================================
   Interpreta el texto impreso en la caja ("LOTE 2022476  VCTO 02.2029")
   o un código GS1 (DataMatrix / GS1-128) para obtener lote y fechas.
   Solo devuelve lo que realmente está escrito: si algo no se reconoce
   con seguridad, queda vacío para que el usuario lo escriba.
   ===================================================================== */
(function (raiz) {
    'use strict';

    const LoteOCR = {};

    const MESES = {
        ENE: 1, JAN: 1, FEB: 2, MAR: 3, ABR: 4, APR: 4, MAY: 5, JUN: 6, JUL: 7, AGO: 8, AUG: 8,
        SET: 9, SEP: 9, OCT: 10, NOV: 11, DIC: 12, DEC: 12,
    };
    const B = '(?<![A-Z0-9])'; // inicio de palabra
    // Etiquetas habituales en envases peruanos e importados (orden: las más largas primero)
    const ET_VENCE = 'F\\.?\\s?(?:DE\\s)?VENC(?:IMIENTO)?\\.?|FECHA\\sDE\\sVENC(?:IMIENTO)?\\.?|VENCIMIENTO|VENCE|VENC\\.?|VCMTO\\.?|VCTO\\.?|VCT\\.?|VTO\\.?|V\\.?\\s?C\\.?\\s?T\\.?\\s?O\\.?|EXPIRY\\s?DATE|EXPIRY|EXPIRA|EXP\\.?|CADUCIDAD|CAD\\.?|F\\.\\s?V\\.?|FV|USE\\sBEFORE|VAL(?:IDO|IDEZ)?\\.?';
    const ET_FAB = 'F\\.?\\s?(?:DE\\s)?FAB(?:RICACION)?\\.?|FECHA\\sDE\\sFAB(?:RICACION)?\\.?|FABRICACION|FABRICADO|FAB\\.?|ELABORACION|ELAB\\.?|F\\.\\s?F\\.?|F\\.\\s?E\\.?|MFG\\.?|MFD\\.?|MANUFACTURED|PROD\\.?';
    const ET_LOTE = 'LOTE|LOT|BATCH|LT|L(?=\\s?[:.#]|\\s?\\d)';
    const SEP = '[\\s:.#°º=\\-]*';

    const pad = n => String(n).padStart(2, '0');
    const ultimoDia = (a, m) => new Date(Date.UTC(a, m, 0)).getUTCDate();
    const anio = t => { const n = Number(t); return t.length === 2 ? 2000 + n : n; };

    /** Corrige confusiones típicas del OCR dentro de una fecha numérica. */
    function digitos(s) {
        return s.replace(/[OQD]/g, '0').replace(/[IL|!]/g, '1').replace(/Z/g, '2').replace(/S/g, '5').replace(/B/g, '8').replace(/G/g, '6');
    }

    /**
     * Interpreta una fecha al inicio de `s`. finDeMes: si solo hay mes/año usa el último día
     * del mes (convención para vencimientos) o el primero (fabricación).
     */
    function leerFecha(s, finDeMes) {
        s = s.trim();
        const ok = (a, m, d) => {
            if (!(m >= 1 && m <= 12) || a < 2000 || a > 2099) return null;
            const conDia = d !== undefined;
            if (!conDia) d = finDeMes ? ultimoDia(a, m) : 1;
            if (!(d >= 1 && d <= ultimoDia(a, m))) return null;
            return { fecha: `${a}-${pad(m)}-${pad(d)}`, conDia };
        };
        let r;
        // Mes en letras: FEB 2029, FEB-29, 15 FEB 2029
        if ((r = /^(?:(\d{1,2})[\s.\-/]?)?([A-Z]{3})[A-Z]*[\s.\-/]*(\d{4}|\d{2})(?!\d)/.exec(s)) && MESES[r[2]]) {
            const v = ok(anio(r[3]), MESES[r[2]], r[1] ? Number(r[1]) : undefined);
            if (v) return { ...v, texto: r[0] };
        }
        const t = digitos(s.slice(0, 14));
        // AAAA-MM(-DD)
        if ((r = /^(20\d{2})[.\-/](\d{1,2})(?:[.\-/](\d{1,2}))?(?!\d)/.exec(t))) {
            const v = ok(Number(r[1]), Number(r[2]), r[3] ? Number(r[3]) : undefined);
            if (v) return { ...v, texto: s.slice(0, r[0].length) };
        }
        // DD/MM/AAAA o DD.MM.AA
        if ((r = /^(\d{1,2})[.\-/\s](\d{1,2})[.\-/\s](\d{4}|\d{2})(?!\d)/.exec(t))) {
            const v = ok(anio(r[3]), Number(r[2]), Number(r[1]));
            if (v) return { ...v, texto: s.slice(0, r[0].length) };
        }
        // MM/AAAA, MM.AA, MM AAAA
        if ((r = /^(\d{1,2})[.\-/\s]{1,2}(\d{4}|\d{2})(?!\d)/.exec(t))) {
            const v = ok(anio(r[2]), Number(r[1]));
            if (v) return { ...v, texto: s.slice(0, r[0].length) };
        }
        // MMAAAA pegado (022029)
        if ((r = /^(\d{2})(20\d{2})(?!\d)/.exec(t))) {
            const v = ok(Number(r[2]), Number(r[1]));
            if (v) return { ...v, texto: s.slice(0, r[0].length) };
        }
        return null;
    }

    function normalizar(texto) {
        return String(texto || '').toUpperCase()
            .normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[‘’´`]/g, "'").replace(/[—–]/g, '-')
            .replace(/[ \t]+/g, ' ');
    }

    /** Busca la fecha que sigue a una etiqueta (VCTO, FAB…). */
    function fechaTrasEtiqueta(t, etiquetas, finDeMes) {
        const re = new RegExp('(?<![A-Z])(?:' + etiquetas + ')' + SEP, 'g'); // puede ir pegada a un número
        let m;
        while ((m = re.exec(t))) {
            const f = leerFecha(t.slice(m.index + m[0].length, m.index + m[0].length + 24), finDeMes);
            if (f) return { ...f, etiqueta: m[0].trim() };
        }
        return null;
    }

    function loteTrasEtiqueta(t) {
        const re = new RegExp(B + '(?:' + ET_LOTE + ')(?:\\s?N[O°º.]\\.?)?' + SEP + '([A-Z0-9][A-Z0-9\\-/.]{1,29})', 'g');
        const corte = new RegExp('(?:' + ET_VENCE + '|' + ET_FAB + ')$');
        let m;
        while ((m = re.exec(t))) {
            let v = m[1];
            // si el OCR pegó la etiqueta siguiente ("2022476VCTO"), se corta ahí
            const pegada = new RegExp('(?:VENC|VCTO|VCT|VTO|EXP|CAD|FAB|ELAB|MFG|FV|F\\.V)').exec(v);
            if (pegada && pegada.index >= 3) v = v.slice(0, pegada.index);
            if (corte.test(v)) continue;
            v = v.replace(/[.\-/]+$/, '');
            if (v.length >= 3 && /\d/.test(v)) return v;
        }
        return null;
    }

    /** Fechas sin etiqueta (MM/AAAA o DD/MM/AAAA con separador). */
    function fechasSueltas(t) {
        const res = [], re = /(?<![\dA-Z])(?:\d{1,2}[.\-/]\d{1,2}[.\-/](?:\d{4}|\d{2})|\d{1,2}[.\-/](?:20\d{2})|[A-Z]{3}[.\-/ ]?20\d{2})(?![\d])/g;
        let m;
        while ((m = re.exec(t))) { const f = leerFecha(m[0], true); if (f) res.push(f); }
        return res;
    }

    /**
     * Analiza el texto reconocido.
     * fuentes: el texto tal como se leyó para cada dato (sirve para medir la confianza del OCR).
     * @returns {{lote: ?string, vencimiento: ?string, fabricacion: ?string, avisos: string[], fuentes: object}}
     */
    LoteOCR.analizar = function (texto) {
        const t = normalizar(texto);
        const res = { lote: loteTrasEtiqueta(t), vencimiento: null, fabricacion: null, avisos: [], fuentes: {} };
        if (res.lote) res.fuentes.lote = res.lote;
        const v = fechaTrasEtiqueta(t, ET_VENCE, true);
        const f = fechaTrasEtiqueta(t, ET_FAB, false);
        if (v) { res.vencimiento = v.fecha; res.fuentes.vencimiento = v.texto; if (!v.conDia) res.avisos.push('El envase indica solo mes y año: se usa el último día del mes.'); }
        if (f) { res.fabricacion = f.fecha; res.fuentes.fabricacion = f.texto; }
        if (!v) {
            // Sin etiqueta legible: solo se usa si hay exactamente dos fechas (la mayor es el vencimiento)
            const sueltas = fechasSueltas(t).filter(x => !f || x.fecha !== f.fecha);
            if (sueltas.length === 1 && f && sueltas[0].fecha > f.fecha) { res.vencimiento = sueltas[0].fecha; res.fuentes.vencimiento = sueltas[0].texto; }
            if (sueltas.length === 2 && !f) {
                sueltas.sort((a, b) => a.fecha.localeCompare(b.fecha));
                res.vencimiento = sueltas[1].fecha; res.fuentes.vencimiento = sueltas[1].texto;
                res.fabricacion = leerFecha(sueltas[0].texto, false).fecha; res.fuentes.fabricacion = sueltas[0].texto;
            }
            if (res.vencimiento) res.avisos.push('No se leyó la palabra "VCTO/VENC": confirme la fecha.');
        }
        if (res.vencimiento && res.fabricacion && res.fabricacion >= res.vencimiento) { res.fabricacion = null; delete res.fuentes.fabricacion; }
        return res;
    };

    /**
     * Confianza (0-100) del OCR para un texto: la menor de las palabras que lo forman.
     * palabras: [{texto, confianza}] tal como las entrega Tesseract.
     */
    LoteOCR.confianza = function (fuente, palabras) {
        if (!fuente) return 0;
        const limpiar = s => normalizar(s).replace(/\s+/g, '');
        const partes = normalizar(fuente).split(/\s+/).filter(p => p.length >= 2);
        let minima = 100;
        for (const p of partes) {
            const pal = palabras.filter(w => { const x = limpiar(w.texto); return x.length >= 2 && (x.includes(p) || p.includes(x)); });
            if (!pal.length) return 0;
            minima = Math.min(minima, Math.max(...pal.map(w => w.confianza)));
        }
        return minima;
    };

    /* ---------- GS1: DataMatrix / GS1-128 ---------- */
    const AI_FIJOS = { '00': 18, '01': 14, '02': 14, '11': 6, '12': 6, '13': 6, '15': 6, '16': 6, '17': 6 };
    function fechaGS1(aammdd, finDeMes) {
        const a = 2000 + Number(aammdd.slice(0, 2)), m = Number(aammdd.slice(2, 4)), d = Number(aammdd.slice(4, 6));
        if (!(m >= 1 && m <= 12)) return null;
        const dia = d === 0 ? (finDeMes ? ultimoDia(a, m) : 1) : d;
        return dia <= ultimoDia(a, m) ? `${a}-${pad(m)}-${pad(dia)}` : null;
    }

    /** Lee un código GS1 (con separador GS o con paréntesis). Devuelve null si no lo es. */
    LoteOCR.gs1 = function (crudo) {
        let s = String(crudo || '').replace(/^\][A-Za-z]\d/, '');
        const ais = {};
        if (/^\(\d{2,4}\)/.test(s)) {
            const re = /\((\d{2,4})\)([^(]*)/g; let m;
            while ((m = re.exec(s))) ais[m[1]] = m[2].trim();
        } else {
            s = s.replace(/^\x1d+/, '');
            if (!/^(01|02|10|17|11|21)/.test(s)) return null;
            let i = 0, vueltas = 0;
            while (i < s.length && vueltas++ < 20) {
                const ai = s.slice(i, i + 2);
                if (!/^\d{2}$/.test(ai)) return null;
                if (AI_FIJOS[ai]) { ais[ai] = s.slice(i + 2, i + 2 + AI_FIJOS[ai]); i += 2 + AI_FIJOS[ai]; }
                else {
                    // variables: 10 (lote), 21 (serie), 240, 30… hasta el separador GS
                    const largo = ['24', '25', '71'].includes(ai) ? 3 : (['70', '80', '81', '82'].includes(ai) ? 4 : 2);
                    const clave = s.slice(i, i + largo), fin = s.indexOf('\x1d', i + largo);
                    ais[clave] = s.slice(i + largo, fin === -1 ? s.length : fin);
                    i = fin === -1 ? s.length : fin + 1;
                }
                while (s[i] === '\x1d') i++;
            }
        }
        if (!ais['10'] && !ais['17']) return null;
        const lote = ais['10'] ? ais['10'].replace(/[^A-Za-z0-9\-/.]/g, '').slice(0, 60) : null;
        return {
            lote: lote || null,
            vencimiento: ais['17'] && /^\d{6}$/.test(ais['17']) ? fechaGS1(ais['17'], true) : null,
            fabricacion: ais['11'] && /^\d{6}$/.test(ais['11']) ? fechaGS1(ais['11'], false) : null,
            gtin: ais['01'] || null,
            avisos: [],
        };
    };

    LoteOCR.leerFecha = leerFecha;

    if (typeof module !== 'undefined' && module.exports) module.exports = LoteOCR;
    else raiz.LoteOCR = LoteOCR;
})(typeof window !== 'undefined' ? window : globalThis);
