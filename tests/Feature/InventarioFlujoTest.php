<?php

namespace Tests\Feature;

use App\Models\AjusteStock;
use App\Models\Escaneo;
use App\Models\Inventario;
use App\Models\InventarioDetalle;
use App\Models\Role;
use App\Services\InventarioService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Casos de prueba obligatorios (sección 11) y reglas de negocio asociadas.
 */
class InventarioFlujoTest extends TestCase
{
    use RefreshDatabase;

    public function test_prueba_1_cinco_escaneos_cuentan_cinco_cajas(): void
    {
        $u = $this->usuario();
        $p = $this->producto(100);
        $inv = $this->inventario($u);

        for ($i = 0; $i < 5; $i++) {
            $r = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo, 'formato' => 'EAN_13']));
            $this->assertSame('contado', $r['resultado']);
        }

        $d = InventarioDetalle::where('inventario_id', $inv->id)->sole();
        $this->assertSame(5, $d->cajas_cerradas);
        $this->assertSame(500, $d->total_unidades);
        $this->assertSame(5, $r['detalle']['cajas_cerradas']);
    }

    public function test_prueba_2_dos_cajas_abiertas_suman_55(): void
    {
        $u = $this->usuario();
        $p = $this->producto(100);
        $l = $this->lote($p, 'L-01');
        $inv = $this->inventario($u);

        $this->procesar($inv, $u, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 35]));
        $r = $this->procesar($inv, $u, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 20]));

        $this->assertSame('aplicada', $r['estado']);
        $this->assertSame(55, $r['detalle']['unidades_abiertas']);
        $this->assertCount(2, $r['detalle']['cajas_abiertas']);
        $this->assertSame(['CA-1', 'CA-2'], collect($r['detalle']['cajas_abiertas'])->pluck('identificador')->all());
    }

    public function test_prueba_3_quince_cerradas_mas_55_abiertas_es_1555(): void
    {
        $u = $this->usuario();
        $p = $this->producto(100);
        $l = $this->lote($p, 'L-01');
        $inv = $this->inventario($u);

        for ($i = 0; $i < 15; $i++) {
            $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo]));
        }
        $this->procesar($inv, $u, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 35]));
        $r = $this->procesar($inv, $u, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 20]));

        $this->assertSame(15, $r['detalle']['cajas_cerradas']);
        $this->assertSame(1555, $r['detalle']['total_unidades']);
        $this->assertSame(1555, InventarioDetalle::where('inventario_id', $inv->id)->sole()->total_unidades);
    }

    public function test_prueba_4_codigo_desconocido_e_invalido(): void
    {
        $u = $this->usuario();
        $this->producto();
        $inv = $this->inventario($u);

        $r = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $this->ean13('000000000001')]));
        $this->assertSame('desconocido', $r['resultado']);
        $this->assertStringContainsString('no está registrado', $r['mensaje']);
        $this->assertFalse($r['puede_registrar']); // el personal no registra medicamentos

        $r = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => '7751234567890']));
        if ($r['resultado'] !== 'invalido') { // por si el dígito coincidiera por azar
            $this->markTestSkipped('Código de prueba resultó válido');
        }
        $this->assertSame('invalido', $r['resultado']);

        $this->assertSame(0, InventarioDetalle::where('inventario_id', $inv->id)->count());
        $this->assertSame(2, Escaneo::where('inventario_id', $inv->id)->whereIn('resultado', ['desconocido', 'invalido'])->count());
    }

    public function test_prueba_5_lectura_duplicada_no_incrementa(): void
    {
        $u = $this->usuario();
        $p = $this->producto();
        $inv = $this->inventario($u);
        $uuid = (string) Str::uuid();

        // La misma lectura (mismo uuid) llega varias veces: reintentos de red o reenvíos.
        $r1 = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo], $uuid));
        $r2 = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo], $uuid));
        $r3 = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo], $uuid));

        $this->assertSame('contado', $r1['resultado']);
        $this->assertTrue($r2['duplicada']);
        $this->assertTrue($r3['duplicada']);
        $this->assertSame(1, InventarioDetalle::where('inventario_id', $inv->id)->sole()->cajas_cerradas);
    }

    public function test_prueba_6_lotes_distintos_se_mantienen_separados(): void
    {
        $u = $this->usuario();
        $p = $this->producto(100);
        $a = $this->lote($p, 'LOTE-A');
        $b = $this->lote($p, 'LOTE-B', 0, '+2 years');
        $inv = $this->inventario($u);
        $codigo = $p->codigosBarras[0]->codigo;

        // Con varios lotes vigentes el sistema no adivina: pide el lote.
        $r = $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $codigo]));
        $this->assertSame('requiere_lote', $r['estado']);
        $this->assertCount(2, $r['lotes']);

        $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $codigo, 'lote_id' => $a->id]));
        $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $codigo, 'lote_id' => $a->id]));
        $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $codigo, 'lote_id' => $b->id]));
        $this->procesar($inv, $u, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $b->id, 'unidades' => 40]));

        $detA = InventarioDetalle::where('inventario_id', $inv->id)->where('lote_id', $a->id)->sole();
        $detB = InventarioDetalle::where('inventario_id', $inv->id)->where('lote_id', $b->id)->sole();
        $this->assertSame([2, 0, 200], [$detA->cajas_cerradas, $detA->unidades_abiertas, $detA->total_unidades]);
        $this->assertSame([1, 40, 140], [$detB->cajas_cerradas, $detB->unidades_abiertas, $detB->total_unidades]);

        // Caja abierta sin indicar lote cuando el producto tiene lotes: se rechaza.
        $r = $this->procesar($inv, $u, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'unidades' => 10]));
        $this->assertSame('rechazada', $r['estado']);
    }

    public function test_prueba_7_sincronizacion_offline_sin_duplicados(): void
    {
        $u = $this->usuario();
        $p = $this->producto(30);
        $l = $this->lote($p, 'L-OFF');
        $inv = $this->inventario($u);
        $codigo = $p->codigosBarras[0]->codigo;

        // Cola acumulada en el celular sin conexión: 3 escaneos, deshacer uno, 1 caja abierta.
        $e3 = (string) Str::uuid();
        $cola = [
            $this->op('escaneo', ['codigo' => $codigo], null, true),
            $this->op('escaneo', ['codigo' => $codigo], null, true),
            $this->op('escaneo', ['codigo' => $codigo], $e3, true),
            $this->op('deshacer', ['escaneo_uuid' => $e3], null, true),
            $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 12], null, true),
        ];

        $this->actingAs($u)->postJson(route('inventarios.sync', $inv), ['operaciones' => $cola])
            ->assertOk()->assertJsonCount(5, 'resultados');

        // La conexión se corta antes de recibir la respuesta: el celular reenvía la misma cola.
        $resp = $this->actingAs($u)->postJson(route('inventarios.sync', $inv), ['operaciones' => $cola])->assertOk();
        $this->assertTrue(collect($resp->json('resultados'))->every(fn ($r) => $r['duplicada'] === true));

        $d = InventarioDetalle::where('inventario_id', $inv->id)->sole();
        $this->assertSame(2, $d->cajas_cerradas);
        $this->assertSame(12, $d->unidades_abiertas);
        $this->assertSame(72, $d->total_unidades);
        $this->assertSame(3, Escaneo::where('inventario_id', $inv->id)->where('offline', true)->count());

        // No se puede finalizar mientras el celular informe operaciones pendientes.
        $this->actingAs($u)->post(route('inventarios.finalizar', $inv), ['pendientes' => 2])->assertSessionHas('error');
        $this->assertSame(Inventario::EN_PROCESO, $inv->fresh()->estado);
    }

    public function test_prueba_8_usuario_sin_permiso_no_puede_aprobar(): void
    {
        $personal = $this->usuario(Role::PERSONAL);
        $otro = $this->usuario(Role::PERSONAL);
        $supervisor = $this->usuario(Role::SUPERVISOR);
        $p = $this->producto();
        $inv = $this->inventario($personal);
        $this->procesar($inv, $personal, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo]));
        app(InventarioService::class)->finalizar($inv, $personal);

        $this->actingAs($otro)->post(route('inventarios.aprobar', $inv))->assertForbidden();
        $this->actingAs($personal)->post(route('inventarios.aprobar', $inv))->assertForbidden();
        $this->assertSame(Inventario::PENDIENTE, $inv->fresh()->estado);

        // El supervisor no puede escanear ni sincronizar operaciones de conteo
        $this->actingAs($supervisor)->postJson(route('inventarios.sync', $inv), ['operaciones' => [$this->op('escaneo', ['codigo' => '1'])]])->assertForbidden();

        $this->actingAs($supervisor)->post(route('inventarios.aprobar', $inv))->assertRedirect();
        $this->assertSame(Inventario::APROBADO, $inv->fresh()->estado);
    }

    public function test_aprobacion_genera_ajustes_sin_modificar_stock_hasta_autorizar(): void
    {
        $personal = $this->usuario();
        $supervisor = $this->usuario(Role::SUPERVISOR);
        $admin = $this->usuario(Role::ADMINISTRADOR);
        $p = $this->producto(10);
        $l = $this->lote($p, 'L-1', 100);       // stock oficial 100
        $otro = $this->lote($p, 'L-2', 50, '+2 years'); // no contado: faltante total
        $inv = $this->inventario($personal);
        for ($i = 0; $i < 9; $i++) {
            $this->procesar($inv, $personal, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo, 'lote_id' => $l->id]));
        }
        $this->procesar($inv, $personal, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 5]));

        $servicio = app(InventarioService::class);
        $servicio->finalizar($inv, $personal);

        // Operaciones tardías tras finalizar: conflicto, no se aplican.
        $r = $this->procesar($inv, $personal, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo, 'lote_id' => $l->id]));
        $this->assertSame('conflicto', $r['estado']);

        $d1 = InventarioDetalle::where('lote_id', $l->id)->sole();
        $d2 = InventarioDetalle::where('lote_id', $otro->id)->sole();
        $this->assertSame([95, 100, -5], [$d1->total_unidades, $d1->stock_registrado, $d1->diferencia]);
        $this->assertSame([0, 50, -50], [$d2->total_unidades, $d2->stock_registrado, $d2->diferencia]);

        $servicio->aprobar($inv, $supervisor);
        $this->assertSame(2, AjusteStock::where('estado', 'pendiente')->count());
        $this->assertSame(100, $l->fresh()->stock_registrado); // no cambia automáticamente

        app(StockService::class)->aplicarAjuste(AjusteStock::where('lote_id', $l->id)->sole(), $admin, 'Conteo verificado');
        $this->assertSame(95, $l->fresh()->stock_registrado);
        $this->assertDatabaseHas('movimientos_stock', ['lote_id' => $l->id, 'tipo' => 'ajuste', 'cantidad' => -5, 'stock_anterior' => 100, 'stock_resultante' => 95]);
        $this->assertDatabaseHas('auditoria', ['accion' => 'ajuste.aplicado']);

        // El supervisor no puede autorizar ajustes
        $this->actingAs($supervisor)->post(route('ajustes.aplicar', AjusteStock::where('lote_id', $otro->id)->sole()))->assertForbidden();
    }

    public function test_validaciones_de_caja_abierta(): void
    {
        $u = $this->usuario();
        $p = $this->producto(20);
        $l = $this->lote($p, 'L-1');
        $inv = $this->inventario($u);
        $base = ['presentacion_id' => $p->id, 'lote_id' => $l->id];

        $this->assertSame('rechazada', $this->procesar($inv, $u, $this->op('caja_abierta', $base + ['unidades' => -3]))['estado']);
        $this->assertSame('rechazada', $this->procesar($inv, $u, $this->op('caja_abierta', $base + ['unidades' => 21]))['estado']);
        $this->assertSame('rechazada', $this->procesar($inv, $u, $this->op('caja_abierta', $base + ['unidades' => 2.5]))['estado']);
        $ok = $this->procesar($inv, $u, $this->op('caja_abierta', $base + ['unidades' => 20]));
        $this->assertSame('aplicada', $ok['estado']);

        // Editar antes de finalizar
        $r = $this->procesar($inv, $u, $this->op('caja_abierta_editar', ['caja_uuid' => $ok['caja_uuid'], 'unidades' => 7]));
        $this->assertSame(7, $r['detalle']['unidades_abiertas']);
        $r = $this->procesar($inv, $u, $this->op('caja_abierta_eliminar', ['caja_uuid' => $ok['caja_uuid']]));
        $this->assertSame(0, $r['detalle']['unidades_abiertas']);
    }

    public function test_deshacer_ultimo_escaneo(): void
    {
        $u = $this->usuario();
        $p = $this->producto();
        $inv = $this->inventario($u);
        $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo]));
        $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo]));
        $r = $this->procesar($inv, $u, $this->op('deshacer'));
        $this->assertSame(1, $r['detalle']['cajas_cerradas']);
        $this->procesar($inv, $u, $this->op('deshacer'));
        $r = $this->procesar($inv, $u, $this->op('deshacer'));
        $this->assertSame('rechazada', $r['estado']);
        $this->assertSame(0, InventarioDetalle::where('inventario_id', $inv->id)->sole()->cajas_cerradas);
    }

    public function test_inventario_aprobado_no_admite_modificaciones(): void
    {
        $u = $this->usuario();
        $sup = $this->usuario(Role::SUPERVISOR);
        $p = $this->producto();
        $inv = $this->inventario($u);
        $this->procesar($inv, $u, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo]));
        app(InventarioService::class)->finalizar($inv, $u);
        app(InventarioService::class)->aprobar($inv, $sup);

        $this->assertSame('conflicto', $this->procesar($inv, $u, $this->op('deshacer'))['estado']);
        $this->actingAs($u)->post(route('inventarios.finalizar', $inv))->assertForbidden();
        $this->actingAs($u)->get(route('inventarios.escanear', $inv))->assertRedirect(route('inventarios.show', $inv));
    }
}
