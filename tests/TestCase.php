<?php

namespace Tests;

use App\Models\Inventario;
use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\Presentacion;
use App\Models\Role;
use App\Models\User;
use App\Services\InventarioService;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected bool $sembrarRoles = true;

    protected function setUp(): void
    {
        parent::setUp();
        if ($this->sembrarRoles && method_exists($this, 'refreshDatabase')) {
            $this->seed(RolesPermisosSeeder::class);
        }
    }

    protected function usuario(string $rol = Role::PERSONAL): User
    {
        return User::factory()->rol($rol)->create();
    }

    /** Completa un código de 12 dígitos con su dígito de control GS1 (datos de prueba). */
    protected function ean13(string $doce): string
    {
        $suma = 0;
        foreach (array_reverse(str_split($doce)) as $i => $d) {
            $suma += (int) $d * ($i % 2 === 0 ? 3 : 1);
        }

        return $doce.((10 - $suma % 10) % 10);
    }

    /** Producto de prueba con una presentación y un código de barras. */
    protected function producto(int $unidadesPorCaja = 100, ?string $codigo = null): Presentacion
    {
        $m = Medicamento::create([
            'dci' => 'Medicamento de prueba '.Str::random(5), 'concentracion' => '500 mg', 'forma_farmaceutica' => 'Tableta',
            'unidad_medida' => 'tableta', 'stock_minimo' => 0, 'activo' => true,
        ]);
        $p = $m->presentaciones()->create(['descripcion' => "Caja x {$unidadesPorCaja}", 'unidades_por_caja' => $unidadesPorCaja]);
        $p->codigosBarras()->create(['codigo' => $codigo ?? $this->ean13('775'.random_int(100000000, 999999999)), 'tipo' => 'EAN13']);

        return $p->fresh(['codigosBarras', 'medicamento']);
    }

    protected function lote(Presentacion $p, string $numero, int $stock = 0, string $vence = '+1 year'): Lote
    {
        return Lote::create([
            'presentacion_id' => $p->id, 'numero_lote' => $numero, 'fecha_vencimiento' => now()->modify($vence)->toDateString(),
            'estado' => 'activo', 'stock_registrado' => $stock,
        ]);
    }

    protected function inventario(User $u): Inventario
    {
        return app(InventarioService::class)->crear($u, 'general');
    }

    protected function op(string $tipo, array $datos = [], ?string $uuid = null, bool $offline = false): array
    {
        return ['uuid' => $uuid ?? (string) Str::uuid(), 'tipo' => $tipo, 'datos' => $datos, 'offline' => $offline, 'creada_en' => now()->toIso8601String()];
    }

    protected function procesar(Inventario $inv, User $u, array $op): array
    {
        return app(InventarioService::class)->procesarOperacion($inv, $u, $op);
    }
}
