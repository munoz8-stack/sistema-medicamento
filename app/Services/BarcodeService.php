<?php

namespace App\Services;

use App\Models\CodigoBarras;

/**
 * Validación y búsqueda de códigos de barras GS1 (EAN-13, EAN-8, UPC-A, GTIN-14) y Code 128.
 *
 * Un código EAN no contiene nombre, concentración, lote ni vencimiento: solo identifica el producto.
 * Toda la información descriptiva se obtiene del catálogo registrado por la farmacia.
 */
class BarcodeService
{
    private const TIPOS_GTIN = [8 => 'EAN8', 12 => 'UPCA', 13 => 'EAN13', 14 => 'GTIN14'];

    public function normalizar(?string $codigo): string
    {
        return preg_replace('/\s+/', '', trim((string) $codigo));
    }

    /**
     * @return array{valido: bool, tipo: ?string, mensaje: ?string, codigo: string}
     */
    public function validar(?string $codigo, ?string $formato = null): array
    {
        $codigo = $this->normalizar($codigo);

        if ($codigo === '') {
            return $this->resultado(false, null, 'El código está vacío.', $codigo);
        }

        if (ctype_digit($codigo)) {
            $tipo = self::TIPOS_GTIN[strlen($codigo)] ?? null;
            if (! $tipo) {
                return $this->resultado(false, null, 'Longitud no válida: un código GTIN/EAN tiene 8, 12, 13 o 14 dígitos.', $codigo);
            }
            if (! $this->digitoControlValido($codigo)) {
                return $this->resultado(false, $tipo, 'El dígito de control no coincide. Vuelva a escanear el código.', $codigo);
            }

            return $this->resultado(true, $tipo, null, $codigo);
        }

        $formato = strtoupper((string) $formato);
        if (in_array($formato, ['CODE_128', 'CODE128', 'CODE_39', 'CODE39'], true)
            && preg_match('/^[A-Za-z0-9\-\.\/]{4,40}$/', $codigo)) {
            return $this->resultado(true, 'CODE128', null, $codigo);
        }

        return $this->resultado(false, null, 'Formato de código no reconocido.', $codigo);
    }

    /** Dígito de control GS1 (módulo 10, pesos 3-1 desde la derecha). */
    public function digitoControlValido(string $codigo): bool
    {
        $digitos = array_map('intval', str_split($codigo));
        $control = array_pop($digitos);
        $suma = 0;
        foreach (array_reverse($digitos) as $i => $d) {
            $suma += $d * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - ($suma % 10)) % 10 === $control;
    }

    /**
     * Variantes equivalentes: un UPC-A de 12 dígitos es el mismo GTIN que el EAN-13 con un 0 inicial.
     */
    public function variantes(string $codigo): array
    {
        $v = [$codigo];
        if (strlen($codigo) === 12 && ctype_digit($codigo)) {
            $v[] = '0'.$codigo;
        }
        if (strlen($codigo) === 13 && str_starts_with($codigo, '0')) {
            $v[] = substr($codigo, 1);
        }

        return $v;
    }

    public function buscar(string $codigo): ?CodigoBarras
    {
        return CodigoBarras::with('presentacion.medicamento.laboratorio')
            ->whereIn('codigo', $this->variantes($this->normalizar($codigo)))
            ->first();
    }

    private function resultado(bool $valido, ?string $tipo, ?string $mensaje, string $codigo): array
    {
        return compact('valido', 'tipo', 'mensaje', 'codigo');
    }
}
