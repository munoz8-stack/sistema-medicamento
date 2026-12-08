<?php

namespace Tests\Unit;

use App\Services\BarcodeService;
use App\Services\InventarioService;
use PHPUnit\Framework\TestCase;

class BarcodeServiceTest extends TestCase
{
    public function test_valida_digito_de_control_ean13(): void
    {
        $s = new BarcodeService;
        $this->assertTrue($s->validar('4006381333931')['valido']);       // EAN-13 válido
        $this->assertSame('EAN13', $s->validar('4006381333931')['tipo']);
        $this->assertFalse($s->validar('4006381333932')['valido']);      // dígito de control alterado
        $this->assertTrue($s->validar('96385074')['valido']);            // EAN-8
        $this->assertTrue($s->validar('036000291452')['valido']);        // UPC-A
        $this->assertFalse($s->validar('12345')['valido']);              // longitud
        $this->assertFalse($s->validar('ABC-123')['valido']);            // alfanumérico sin formato Code128
        $this->assertTrue($s->validar('ABC-123', 'CODE_128')['valido']);
        $this->assertFalse($s->validar('')['valido']);
    }

    public function test_upc_y_ean_equivalentes(): void
    {
        $this->assertContains('0036000291452', (new BarcodeService)->variantes('036000291452'));
    }

    public function test_formula_total_y_diferencia(): void
    {
        // Prueba 3: (15 × 100) + 55 = 1555
        $this->assertSame(1555, InventarioService::calcularTotal(15, 100, 55));
        $this->assertSame(-45, InventarioService::calcularDiferencia(1555, 1600));
        $this->expectException(\DomainException::class);
        InventarioService::calcularTotal(-1, 100, 0);
    }
}
