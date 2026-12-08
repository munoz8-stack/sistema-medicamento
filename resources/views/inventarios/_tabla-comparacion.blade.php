{{-- Tabla de existencias físicas vs. registradas. Requiere $comparacion --}}
<div class="tabla-wrap"><table class="tabla responsiva">
    <thead><tr><th></th><th>Medicamento / presentación</th><th>Lote</th><th>Vence</th><th class="num">Cajas cerradas</th><th class="num">× Unid./caja</th><th class="num">Unid. abiertas</th><th class="num">Stock físico</th><th class="num">Stock registrado</th><th class="num">Diferencia</th></tr></thead>
    <tbody>
    @forelse ($comparacion['filas'] as $d)
        @php $dif = $d->diferencia_calculada; @endphp
        <tr class="fila-{{ $d->color }}">
            <td data-label="" style="width:20px"><span class="semaforo {{ $d->color }}" title="{{ $dif === 0 ? 'Coincide' : ($dif < 0 ? 'Faltante' : 'Sobrante') }}"></span></td>
            <td class="principal">{{ $d->presentacion->medicamento->nombre_completo }}<br><small>{{ $d->presentacion->descripcion }}</small></td>
            <td data-label="Lote" class="mono">{{ $d->lote?->numero_lote ?? 'Sin lote' }}</td>
            <td data-label="Vence">{{ $d->lote?->fecha_vencimiento?->format('d/m/Y') ?? '—' }}</td>
            <td data-label="Cajas cerradas" class="num">{{ number_format($d->cajas_cerradas) }}</td>
            <td data-label="Unid. por caja" class="num">{{ $d->unidades_por_caja }}</td>
            <td data-label="Unid. abiertas" class="num">{{ number_format($d->unidades_abiertas) }}</td>
            <td data-label="Stock físico" class="num"><strong>{{ number_format($d->total_unidades) }}</strong></td>
            <td data-label="Stock registrado" class="num">{{ number_format($d->stock_comparado) }}</td>
            <td data-label="Diferencia" class="num num-{{ $d->color }}">{{ $dif > 0 ? '+' : '' }}{{ number_format($dif) }} {{ $dif === 0 ? '' : ($dif < 0 ? 'faltante' : 'sobrante') }}</td>
        </tr>
    @empty
        <tr><td colspan="10" class="vacio">Aún no hay medicamentos contabilizados.</td></tr>
    @endforelse
    </tbody>
    @if ($comparacion['filas']->isNotEmpty())
    <tfoot><tr><td></td><td class="principal">Totales</td><td></td><td></td><td></td><td></td><td></td>
        <td class="num" data-label="Stock físico">{{ number_format($comparacion['resumen']['total_fisico']) }}</td>
        <td class="num" data-label="Stock registrado">{{ number_format($comparacion['resumen']['total_registrado']) }}</td>
        <td class="num" data-label="Diferencia">{{ number_format($comparacion['resumen']['total_fisico'] - $comparacion['resumen']['total_registrado']) }}</td></tr></tfoot>
    @endif
</table></div>
