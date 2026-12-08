@php $v = $lote->vigencia($dias); @endphp
@if ($v === 'vencido')<span class="badge badge-rojo">Vencido</span>
@elseif ($v === 'por_vencer')<span class="badge badge-amarillo">Vence en {{ $lote->diasParaVencer() }} d</span>
@else<span class="badge badge-verde">Vigente</span>@endif
