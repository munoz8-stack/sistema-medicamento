{{-- Campo de código de barras con botón para escanearlo con la cámara.
     Parámetros: $id, $name, $valor (opcional), $placeholder (opcional), $requerido (opcional) --}}
<div class="input-con-boton">
    <input id="{{ $id }}" name="{{ $name }}" class="input mono" value="{{ $valor ?? '' }}" maxlength="48" inputmode="numeric" autocomplete="off"
           placeholder="{{ $placeholder ?? 'Escanee o escriba el código' }}" data-verificar="{{ route('escaner.consultar') }}" @if (! empty($requerido)) required @endif>
    <button type="button" class="btn btn-verde" data-escanear-en="{{ $id }}" aria-label="Escanear código con la cámara" title="Escanear con la cámara">
        <x-icono n="escanear"/><span class="solo-texto">Escanear</span>
    </button>
</div>
@once
@push('scripts')
<script src="{{ asset('vendor/zxing.min.js') }}"></script>
<script src="{{ asset('js/scan-filter.js') }}?v={{ filemtime(public_path('js/scan-filter.js')) }}"></script>
<script src="{{ asset('js/barcode.js') }}?v={{ filemtime(public_path('js/barcode.js')) }}"></script>
<script src="{{ asset('js/escanear-campo.js') }}?v={{ filemtime(public_path('js/escanear-campo.js')) }}"></script>
@endpush
@endonce
