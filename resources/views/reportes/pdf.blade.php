<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><title>{{ $r['titulo'] }}</title>
<style>
    @page { margin: 22mm 12mm 16mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #17212c; }
    header { position: fixed; top: -16mm; left: 0; right: 0; border-bottom: 2px solid #0b5cad; padding-bottom: 4px; }
    header .est { font-size: 11pt; font-weight: bold; color: #06325f; }
    header .area { color: #14915f; font-weight: bold; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #6b7785; border-top: 1px solid #d5dbe3; padding-top: 3px; }
    footer .pag:after { content: "Página " counter(page); }
    h1 { font-size: 13pt; color: #06325f; margin: 0 0 2px; text-transform: uppercase; }
    .meta { width: 100%; margin: 6px 0 10px; border-collapse: collapse; }
    .meta td { padding: 2px 4px; font-size: 8pt; }
    table.datos { width: 100%; border-collapse: collapse; }
    table.datos th { background: #0b5cad; color: #fff; padding: 5px 4px; font-size: 7.5pt; text-align: left; }
    table.datos td { padding: 4px; border-bottom: 1px solid #e8ecf1; vertical-align: top; }
    table.datos tr:nth-child(even) td { background: #f6f8fb; }
    table.datos tfoot td { font-weight: bold; background: #e8ecf1; border-top: 1.5px solid #0b5cad; }
    .num { text-align: right; } .mono { font-family: DejaVu Sans Mono, monospace; }
    .fila-rojo td { color: #9b2a2a; } .fila-amarillo td { color: #7a5500; }
    .firmas { margin-top: 40px; width: 100%; } .firmas td { width: 33%; text-align: center; padding-top: 30px; font-size: 8pt; }
    .firmas span { border-top: 1px solid #3d4854; padding: 3px 20px 0; }
</style></head>
<body>
<header><div class="est">{{ $r['establecimiento'] }}</div><div class="area">{{ $r['area'] }}</div></header>
<footer><span class="pag"></span> · Generado el {{ $r['fecha']->format('d/m/Y H:i') }} por {{ $usuario }} · Sistema de Inventario Farmacéutico</footer>
<h1>{{ $r['titulo'] }}</h1>
<table class="meta">
    <tr><td><strong>Fecha del reporte:</strong> {{ $r['fecha']->format('d/m/Y H:i') }}</td><td><strong>Responsable:</strong> {{ $r['responsable'] ?? '—' }}</td></tr>
    <tr><td colspan="2"><strong>Detalle:</strong> {{ $r['subtitulo'] }}</td></tr>
    @if ($r['inventario'])<tr><td><strong>Inventario:</strong> {{ $r['inventario']->codigo }} ({{ $r['inventario']->estado_texto }})</td>
        <td><strong>Período:</strong> {{ $r['inventario']->fecha_inicio->format('d/m/Y H:i') }} — {{ $r['inventario']->fecha_fin?->format('d/m/Y H:i') ?? 'en proceso' }}</td></tr>@endif
</table>
@include('reportes._tabla', ['clase' => 'datos'])
@if (in_array($r['tipo'], \App\Services\ReporteService::REQUIEREN_INVENTARIO))
<table class="firmas"><tr><td><span>Responsable del inventario</span></td><td><span>Revisado por</span></td><td><span>Jefe del establecimiento</span></td></tr></table>
@endif
</body></html>
