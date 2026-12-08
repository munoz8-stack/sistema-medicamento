<table class="{{ $clase ?? 'tabla responsiva' }}">
    <thead><tr>@foreach ($r['columnas'] as $k => $t)<th class="{{ in_array($k, $r['columnas_numericas']) ? 'num' : '' }}">{{ $t }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($r['filas'] as $fila)
        <tr class="{{ isset($fila['diferencia']) ? ($fila['diferencia'] < 0 ? 'fila-rojo' : ($fila['diferencia'] > 0 ? 'fila-amarillo' : 'fila-verde')) : '' }}">
        @foreach ($r['columnas'] as $k => $t)
            @php $v = $fila[$k] ?? ''; @endphp
            <td data-label="{{ $t }}" class="{{ $loop->first ? 'principal' : '' }} {{ in_array($k, $r['columnas_numericas']) ? 'num' : '' }} {{ $k === 'codigo' ? 'mono' : '' }}">{{ is_int($v) ? number_format($v) : $v }}</td>
        @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($r['columnas']) }}" style="text-align:center;padding:1.5rem">Sin registros para este reporte.</td></tr>
    @endforelse
    </tbody>
    @if (! empty($r['totales']) && count($r['filas']))
    <tfoot><tr>@foreach ($r['columnas'] as $k => $t)
        <td data-label="{{ $t }}" class="{{ $loop->first ? 'principal' : '' }} num">{{ $loop->first ? 'TOTAL' : (array_key_exists($k, $r['totales']) ? number_format($r['totales'][$k]) : '') }}</td>
    @endforeach</tr></tfoot>
    @endif
</table>
