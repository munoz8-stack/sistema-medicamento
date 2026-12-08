@php $c = ['en_proceso' => 'azul', 'pendiente_revision' => 'amarillo', 'aprobado' => 'verde', 'observado' => 'rojo', 'anulado' => 'gris'][$estado] ?? 'gris'; @endphp
<span class="badge badge-{{ $c }}">{{ \App\Models\Inventario::ESTADOS[$estado] ?? $estado }}</span>
