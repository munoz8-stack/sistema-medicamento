// Ejecutar: node tests/js/scan-filter.test.cjs
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
// El archivo del navegador se evalúa como script clásico (el proyecto usa "type": "module").
const modulo = { exports: {} };
new Function('module', fs.readFileSync(path.join(__dirname, '../../public/js/scan-filter.js'), 'utf8'))(modulo);
const ScanFilter = modulo.exports;

const EAN = '7751234567893';
let t = 0;
const f = new ScanFilter({ confirmaciones: 2, pausaMs: 2000, ausenciaMs: 1000 });
const contar = (codigo, dt = 100) => { t += dt; return f.leer(codigo, t); };

// Prueba 5: la caja permanece 10 s frente a la cámara (≈10 decodificaciones/s) → 1 sola caja
let cajas = 0;
for (let i = 0; i < 100; i++) if (contar(EAN)) cajas++;
assert.equal(cajas, 1, 'mantener la caja frente a la cámara debe contar una sola vez');

// La caja sale del encuadre 1.2 s y entra otra caja igual → cuenta la segunda
t += 1200;
let segunda = 0;
for (let i = 0; i < 10; i++) if (contar(EAN)) segunda++;
assert.equal(segunda, 1, 'una nueva caja del mismo producto debe contarse tras salir del encuadre');

// Una lectura aislada (posible error de lectura) no se acepta sin confirmación
const g = new ScanFilter({ confirmaciones: 2 });
assert.equal(g.leer('7750000000001', 0), null);
assert.equal(g.leer('7750000000002', 50), null);
assert.equal(g.leer('7750000000002', 100), '7750000000002');

// Prueba 1: cinco cajas presentadas una tras otra → cinco conteos
const h = new ScanFilter({ confirmaciones: 2, pausaMs: 1500, ausenciaMs: 800 });
let reloj = 0, total = 0;
for (let caja = 0; caja < 5; caja++) {
    for (let i = 0; i < 15; i++) { reloj += 100; if (h.leer(EAN, reloj)) total++; } // 1.5 s frente a la cámara
    reloj += 900; // se retira la caja
}
assert.equal(total, 5, 'cinco cajas deben contarse cinco veces');

console.log('scan-filter: todas las pruebas pasaron');
