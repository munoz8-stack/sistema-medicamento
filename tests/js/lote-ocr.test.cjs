/* Pruebas del intérprete de lote y vencimiento: node tests/js/lote-ocr.test.cjs */
const assert = require('assert');
// El archivo del navegador se evalúa como script clásico (el proyecto usa "type": "module").
const modulo = { exports: {} };
new Function('module', require('fs').readFileSync(require('path').join(__dirname, '../../public/js/lote-ocr.js'), 'utf8'))(modulo);
const LoteOCR = modulo.exports;

const casos = [
    // [texto reconocido, lote, vencimiento, fabricación]
    ['LOTE 2022476\nVCTO 02.2029', '2022476', '2029-02-28', null],
    ['Lote: 2022476  Vcto: 02/2029', '2022476', '2029-02-28', null],
    ['LOTE 2022476 VCTO O2.2O29', '2022476', '2029-02-28', null],          // O leída en lugar de 0
    ['LOTE2022476VCTO02.2029', '2022476', '2029-02-28', null],             // texto pegado
    ['L: AB1234-5\nF. VENC.: 15/03/2027\nF. FAB.: 03/2024', 'AB1234-5', '2027-03-15', '2024-03-01'],
    ['LOT 23K045 EXP 2026-11 MFG 2023-11', '23K045', '2026-11-30', '2023-11-01'],
    ['BATCH NO. X9921 EXP: NOV 2027', 'X9921', '2027-11-30', null],
    ['LOTE N° 1045A\nFV: DIC-26', '1045A', '2026-12-31', null],
    ['FAB: 01/2024  VENC: 01/2027  LOTE: 240113', '240113', '2027-01-31', '2024-01-01'],
    ['TABLETAS RECUBIERTAS 500 mg', null, null, null],                     // sin datos: no inventa
    ['LOTE NUMERO VCTO', null, null, null],
    ['VCTO 13.2029', null, null, null],                                    // mes imposible
];

for (const [texto, lote, venc, fab] of casos) {
    const r = LoteOCR.analizar(texto);
    assert.strictEqual(r.lote, lote, `lote de "${texto}" → ${r.lote}`);
    assert.strictEqual(r.vencimiento, venc, `vencimiento de "${texto}" → ${r.vencimiento}`);
    assert.strictEqual(r.fabricacion, fab, `fabricación de "${texto}" → ${r.fabricacion}`);
}

// Solo mes y año → aviso de fin de mes; con día no
assert.ok(LoteOCR.analizar('VCTO 02.2029').avisos.some(a => a.includes('último día')));
assert.strictEqual(LoteOCR.analizar('VENC 15/03/2027').avisos.length, 0);

// Confianza: la menor de las palabras que forman el dato
const pal = [{ texto: 'LOTE', confianza: 92 }, { texto: '2822476', confianza: 41 }, { texto: 'VCTO', confianza: 88 }, { texto: '02.2029', confianza: 95 }];
let r = LoteOCR.analizar('LOTE 2822476 VCTO 02.2029');
assert.strictEqual(LoteOCR.confianza(r.fuentes.lote, pal), 41);
assert.strictEqual(LoteOCR.confianza(r.fuentes.vencimiento, pal), 95);
r = LoteOCR.analizar('LOTE2022476VCTO02.2029');   // todo en una palabra
assert.strictEqual(LoteOCR.confianza(r.fuentes.vencimiento, [{ texto: 'LOTE2022476VCTO02.2029', confianza: 80 }]), 80);

// GS1 DataMatrix con separador GS (FNC1)
let g = LoteOCR.gs1('0107750215074305' + '17290228' + '10' + '2022476' + '\x1d' + '21ABC123');
assert.deepStrictEqual([g.gtin, g.vencimiento, g.lote], ['07750215074305', '2029-02-28', '2022476']);
// día 00 = fin de mes; lote al final sin separador
g = LoteOCR.gs1(']d20107750215074305172902001022AB-7');
assert.deepStrictEqual([g.vencimiento, g.lote], ['2029-02-28', '22AB-7']);
// formato legible con paréntesis
g = LoteOCR.gs1('(01)07750215074305(11)240115(17)270131(10)L-5521');
assert.deepStrictEqual([g.fabricacion, g.vencimiento, g.lote], ['2024-01-15', '2027-01-31', 'L-5521']);
// un EAN-13 normal no es GS1 con lote
assert.strictEqual(LoteOCR.gs1('7750215074305'), null);

console.log('lote-ocr: todas las pruebas pasaron (' + casos.length + ' textos + GS1)');
