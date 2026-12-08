<?php

namespace Tests\Feature;

use App\Models\AjusteStock;
use App\Models\Role;
use App\Services\InventarioService;
use App\Services\ReporteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifica que todas las interfaces se rendericen y que los reportes se generen en PDF y Excel.
 */
class PantallasTest extends TestCase
{
    use RefreshDatabase;

    private function escenario(): array
    {
        $admin = $this->usuario(Role::ADMINISTRADOR);
        $personal = $this->usuario(Role::PERSONAL);
        $sup = $this->usuario(Role::SUPERVISOR);
        $p = $this->producto(100);
        $l = $this->lote($p, 'L-100', 1600);
        $this->lote($p, 'L-VENC', 30, '-10 days');
        $inv = $this->inventario($personal);
        for ($i = 0; $i < 15; $i++) {
            $this->procesar($inv, $personal, $this->op('escaneo', ['codigo' => $p->codigosBarras[0]->codigo, 'lote_id' => $l->id]));
        }
        $this->procesar($inv, $personal, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 35]));
        $this->procesar($inv, $personal, $this->op('caja_abierta', ['presentacion_id' => $p->id, 'lote_id' => $l->id, 'unidades' => 20]));
        app(InventarioService::class)->finalizar($inv, $personal);
        app(InventarioService::class)->aprobar($inv, $sup);
        $activo = $this->inventario($personal);

        return compact('admin', 'personal', 'sup', 'p', 'l', 'inv', 'activo');
    }

    public function test_pantallas_del_administrador(): void
    {
        $e = $this->escenario();
        $this->actingAs($e['admin']);
        $m = $e['p']->medicamento;
        $rutas = [
            route('dashboard'), route('medicamentos.index'), route('medicamentos.index', ['q' => 'prueba']), route('medicamentos.create', ['codigo' => '7751234567893']),
            route('medicamentos.show', $m), route('medicamentos.edit', $m), route('lotes.index'), route('lotes.index', ['vigencia' => 'vencidos']),
            route('lotes.create'), route('lotes.show', $e['l']), route('lotes.edit', $e['l']), route('inventarios.index'), route('historial'),
            route('inventarios.create'), route('inventarios.show', $e['inv']), route('inventarios.comparacion', $e['inv']),
            route('inventarios.show', $e['activo']), route('inventarios.escanear', $e['activo']), route('escaner', ['consulta' => 1]),
            route('ajustes.index'), route('reportes.index'), route('usuarios.index'), route('usuarios.create'), route('usuarios.edit', $e['personal']),
            route('configuracion.index'), route('auditoria.index'), route('api.catalogo'), route('inventarios.estado', $e['activo']),
        ];
        foreach ($rutas as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('dashboard'))->assertSee('Medicamentos registrados')->assertSee('Lotes vencidos con stock');
        $this->get(route('inventarios.show', $e['inv']))->assertSee('1,555');
    }

    public function test_reportes_en_pantalla_pdf_y_excel(): void
    {
        $e = $this->escenario();
        $this->actingAs($e['sup']);
        foreach (array_keys(ReporteService::TIPOS) as $tipo) {
            $q = ['tipo' => $tipo, 'inventario_id' => $e['inv']->id, 'medicamento_id' => $e['p']->medicamento_id];
            $this->get(route('reportes.generar', $q + ['formato' => 'ver']))->assertOk();
            $pdf = $this->get(route('reportes.generar', $q + ['formato' => 'pdf']));
            $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
            $xls = $this->get(route('reportes.generar', $q + ['formato' => 'excel']));
            $xls->assertOk();
            $this->assertStringContainsString('spreadsheetml', $xls->headers->get('content-type'));
        }
        $this->get(route('reportes.generar', ['tipo' => 'inventario_general', 'formato' => 'ver', 'inventario_id' => $e['inv']->id]))
            ->assertSee('1,555')->assertSee('L-100');
    }

    public function test_pantallas_y_restricciones_del_personal(): void
    {
        $e = $this->escenario();
        $this->actingAs($e['personal']);
        foreach ([route('dashboard'), route('medicamentos.index'), route('lotes.index'), route('inventarios.index'), route('historial'),
            route('inventarios.escanear', $e['activo']), route('configuracion.index'), route('escaner', ['consulta' => 1])] as $url) {
            $this->get($url)->assertSuccessful();
        }
        // "Escanear" lleva directo al inventario en proceso del trabajador
        $this->get(route('escaner'))->assertRedirect(route('inventarios.escanear', $e['activo']));
        foreach ([route('usuarios.index'), route('reportes.index'), route('medicamentos.create'), route('auditoria.index'), route('ajustes.index'), route('lotes.edit', $e['l'])] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('ajustes.aplicar', AjusteStock::first() ?? 0))->assertStatus(AjusteStock::exists() ? 403 : 404);
        $this->put(route('configuracion.update'), [])->assertForbidden();
    }

    public function test_login_logout_y_cuenta_desactivada(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->get(route('login'))->assertOk();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => 'admin@farmacia.local', 'password' => 'incorrecta'])->assertSessionHasErrors('email');
        $this->post(route('login'), ['email' => 'admin@farmacia.local', 'password' => env('ADMIN_PASSWORD', 'CambiarClave2026!')])->assertRedirect(route('dashboard'));
        $this->post(route('logout'))->assertRedirect(route('login'));

        $u = $this->usuario();
        $u->update(['activo' => false]);
        $this->post(route('login'), ['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->actingAs($u)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('password.request'))->assertOk();
    }

    public function test_registrar_medicamento_desde_codigo_desconocido_y_evitar_duplicados(): void
    {
        $admin = $this->usuario(Role::ADMINISTRADOR);
        $codigo = $this->ean13('775000123456');
        $datos = ['dci' => 'Amoxicilina', 'concentracion' => '500 mg', 'forma_farmaceutica' => 'Cápsula', 'unidad_medida' => 'cápsula',
            'stock_minimo' => 100, 'presentacion' => 'Caja x 100 cápsulas', 'unidades_por_caja' => 100, 'codigo_barras' => $codigo, 'laboratorio' => 'Laboratorio X'];
        $this->actingAs($admin)->post(route('medicamentos.store'), $datos)->assertRedirect();
        $this->assertDatabaseHas('codigos_barras', ['codigo' => $codigo]);
        // mismo código para otro producto: rechazado
        $this->post(route('medicamentos.store'), array_merge($datos, ['dci' => 'Otro']))->assertSessionHasErrors('codigo_barras');
        // mismo producto (sin código): rechazado
        $this->post(route('medicamentos.store'), array_merge($datos, ['codigo_barras' => null, 'dci' => 'AMOXICILINA']))->assertSessionHasErrors('dci');
        // código con dígito de control inválido
        $this->post(route('medicamentos.store'), array_merge($datos, ['dci' => 'Nuevo', 'codigo_barras' => substr($codigo, 0, 12).((int) substr($codigo, -1) + 1) % 10]))->assertSessionHasErrors('codigo_barras');
    }

    public function test_no_permite_redireccion_abierta_tras_registrar(): void
    {
        $admin = $this->usuario(Role::ADMINISTRADOR);
        $base = ['concentracion' => '1 g', 'forma_farmaceutica' => 'Tableta', 'unidad_medida' => 'tableta', 'stock_minimo' => 0, 'presentacion' => 'Caja x 10', 'unidades_por_caja' => 10];
        foreach (['http://localhost.evil.com/', url('/').'.evil.com/x', 'http://usuario@evil.com/', '//evil.com/x', 'https://evil.com'] as $i => $malo) {
            $r = $this->actingAs($admin)->post(route('medicamentos.store'), $base + ['dci' => 'Prueba '.$i, 'volver' => $malo]);
            $this->assertStringStartsWith(url('/medicamentos/'), $r->headers->get('Location'), "redirigió a: {$malo}");
        }
        $r = $this->post(route('medicamentos.store'), $base + ['dci' => 'Prueba ok', 'volver' => url('/inventarios/1/escanear')]);
        $r->assertRedirect(url('/inventarios/1/escanear'));
    }
}
