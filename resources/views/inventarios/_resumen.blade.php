@php $r = $comparacion['resumen']; @endphp
<div class="stats">
    <div class="stat"><span class="valor">{{ $r['renglones'] }}</span><span class="etiqueta">Renglones (presentación + lote)</span></div>
    <div class="stat verde"><span class="valor">{{ number_format($r['total_fisico']) }}</span><span class="etiqueta">Unidades contadas</span></div>
    <div class="stat verde"><span class="ico"><span class="semaforo verde"></span></span><span class="valor">{{ $r['coincidentes'] }}</span><span class="etiqueta">Coinciden</span></div>
    <div class="stat rojo"><span class="ico"><span class="semaforo rojo"></span></span><span class="valor">{{ $r['con_faltante'] }}</span><span class="etiqueta">Faltantes · {{ number_format($r['unidades_faltantes']) }} u.</span></div>
    <div class="stat amarillo"><span class="ico"><span class="semaforo amarillo"></span></span><span class="valor">{{ $r['con_sobrante'] }}</span><span class="etiqueta">Sobrantes · {{ number_format($r['unidades_sobrantes']) }} u.</span></div>
    <div class="stat"><span class="valor">{{ number_format($r['total_registrado']) }}</span><span class="etiqueta">Unidades registradas</span></div>
</div>
