/**
 * Filtro de lecturas del escáner (Prueba 5: lectura duplicada).
 *
 * La cámara decodifica el mismo código muchas veces por segundo mientras la caja sigue enfrente.
 * Reglas para aceptar una lectura como "una caja":
 *  1. Confirmación: el mismo código debe leerse en `confirmaciones` cuadros seguidos (descarta lecturas erróneas).
 *  2. Tras aceptar un código, ese código queda bloqueado hasta que:
 *       a) pase al menos `pausaMs` desde la aceptación, y
 *       b) el código deje de verse durante `ausenciaMs` (la caja salió del encuadre).
 *     Mientras la caja permanezca frente a la cámara nunca se vuelve a contar.
 *  3. Un código distinto se acepta en cuanto se confirma (otra caja de otro producto).
 */
(function (global) {
    class ScanFilter {
        constructor(opciones = {}) {
            this.confirmaciones = opciones.confirmaciones ?? 2;
            this.ventanaConfirmacionMs = opciones.ventanaConfirmacionMs ?? 1200;
            this.pausaMs = opciones.pausaMs ?? 2000;
            this.ausenciaMs = opciones.ausenciaMs ?? Math.min(1000, Math.round((opciones.pausaMs ?? 2000) / 2));
            this.reiniciar();
        }

        reiniciar() {
            this.candidato = null;      // código que se está confirmando
            this.vecesCandidato = 0;
            this.ultimaVezCandidato = 0;
            this.bloqueados = new Map(); // código -> { aceptadoEn, vistoEn }
        }

        /** Registra una decodificación. Devuelve el código si debe contarse, o null. */
        leer(codigo, ahora = Date.now()) {
            if (!codigo) return null;

            const bloqueo = this.bloqueados.get(codigo);
            if (bloqueo) {
                const ausente = ahora - bloqueo.vistoEn >= this.ausenciaMs;
                const pausaCumplida = ahora - bloqueo.aceptadoEn >= this.pausaMs;
                if (!(ausente && pausaCumplida)) {
                    bloqueo.vistoEn = ahora;   // sigue frente a la cámara
                    return null;
                }
                this.bloqueados.delete(codigo); // la caja salió y volvió: puede ser otra caja igual
            }

            if (this.candidato === codigo && ahora - this.ultimaVezCandidato <= this.ventanaConfirmacionMs) {
                this.vecesCandidato++;
            } else {
                this.candidato = codigo;
                this.vecesCandidato = 1;
            }
            this.ultimaVezCandidato = ahora;

            if (this.vecesCandidato >= this.confirmaciones) {
                this.candidato = null;
                this.vecesCandidato = 0;
                this.bloqueados.set(codigo, { aceptadoEn: ahora, vistoEn: ahora });
                this.limpiar(ahora);
                return codigo;
            }
            return null;
        }

        /** Se llama cuando un cuadro no contiene código: no hace nada (la ausencia se mide por tiempo). */
        limpiar(ahora = Date.now()) {
            for (const [c, b] of this.bloqueados) {
                if (ahora - b.vistoEn > 60000) this.bloqueados.delete(c);
            }
        }

        /** Permite volver a leer inmediatamente (p. ej. tras elegir un lote). */
        liberar(codigo) {
            this.bloqueados.delete(codigo);
        }
    }

    if (typeof module !== 'undefined' && module.exports) module.exports = ScanFilter;
    else global.ScanFilter = ScanFilter;
})(typeof window !== 'undefined' ? window : globalThis);
