<?php

use App\Http\Controllers\AjusteController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EscanerController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\LoteController;
use App\Http\Controllers\MedicamentoController;
use App\Http\Controllers\PresentacionController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

/* ---------- Invitados ---------- */
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/olvide-contrasena', [PasswordController::class, 'solicitar'])->name('password.request');
    Route::post('/olvide-contrasena', [PasswordController::class, 'enviarEnlace'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/restablecer/{token}', [PasswordController::class, 'formulario'])->name('password.reset');
    Route::post('/restablecer', [PasswordController::class, 'restablecer'])->name('password.update');
});

Route::get('/offline', fn () => view('offline'))->name('offline');

/* ---------- Autenticados ---------- */
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::put('/mi-cuenta/contrasena', [PasswordController::class, 'cambiar'])->name('password.cambiar');

    Route::get('/', DashboardController::class)->name('dashboard');

    // Catálogo
    Route::middleware('permiso:medicamentos.ver')->group(function () {
        Route::get('/medicamentos', [MedicamentoController::class, 'index'])->name('medicamentos.index');
        Route::get('/medicamentos/{medicamento}', [MedicamentoController::class, 'show'])->name('medicamentos.show')->whereNumber('medicamento');
    });
    Route::middleware('permiso:medicamentos.gestionar')->group(function () {
        Route::get('/medicamentos/nuevo', [MedicamentoController::class, 'create'])->name('medicamentos.create');
        Route::post('/medicamentos', [MedicamentoController::class, 'store'])->name('medicamentos.store');
        Route::get('/medicamentos/{medicamento}/editar', [MedicamentoController::class, 'edit'])->name('medicamentos.edit');
        Route::put('/medicamentos/{medicamento}', [MedicamentoController::class, 'update'])->name('medicamentos.update');
        Route::delete('/medicamentos/{medicamento}', [MedicamentoController::class, 'destroy'])->name('medicamentos.destroy');
        Route::patch('/medicamentos/{medicamento}/estado', [MedicamentoController::class, 'alternarEstado'])->name('medicamentos.estado');
        Route::post('/medicamentos/{medicamento}/presentaciones', [PresentacionController::class, 'store'])->name('presentaciones.store');
        Route::put('/presentaciones/{presentacion}', [PresentacionController::class, 'update'])->name('presentaciones.update');
        Route::post('/presentaciones/{presentacion}/codigos', [PresentacionController::class, 'agregarCodigo'])->name('codigos.store');
        Route::delete('/codigos/{codigo}', [PresentacionController::class, 'eliminarCodigo'])->name('codigos.destroy');
    });

    // Lotes y vencimientos
    Route::middleware('permiso:lotes.ver')->group(function () {
        Route::get('/lotes', [LoteController::class, 'index'])->name('lotes.index');
        Route::get('/lotes/{lote}', [LoteController::class, 'show'])->name('lotes.show')->whereNumber('lote');
    });
    Route::middleware('permiso:lotes.crear|lotes.gestionar')->group(function () {
        Route::get('/lotes/nuevo', [LoteController::class, 'create'])->name('lotes.create');
        Route::post('/lotes', [LoteController::class, 'store'])->name('lotes.store');
    });
    Route::middleware('permiso:lotes.gestionar')->group(function () {
        Route::get('/lotes/{lote}/editar', [LoteController::class, 'edit'])->name('lotes.edit');
        Route::put('/lotes/{lote}', [LoteController::class, 'update'])->name('lotes.update');
        Route::post('/lotes/{lote}/movimientos', [LoteController::class, 'movimiento'])->name('lotes.movimiento');
    });

    // Escáner
    Route::get('/escanear', [EscanerController::class, 'index'])->name('escaner');
    Route::post('/escanear/consultar', [EscanerController::class, 'consultar'])->middleware('throttle:240,1')->name('escaner.consultar');
    Route::get('/api/catalogo', [EscanerController::class, 'catalogo'])->name('api.catalogo');

    // Inventarios (la autorización fina está en InventarioPolicy)
    Route::get('/inventarios', [InventarioController::class, 'index'])->name('inventarios.index');
    Route::get('/historial', [InventarioController::class, 'index'])->name('historial');
    Route::get('/inventarios/nuevo', [InventarioController::class, 'create'])->name('inventarios.create');
    Route::post('/inventarios', [InventarioController::class, 'store'])->name('inventarios.store');
    Route::get('/inventarios/{inventario}', [InventarioController::class, 'show'])->name('inventarios.show')->whereNumber('inventario');
    Route::get('/inventarios/{inventario}/escanear', [InventarioController::class, 'escanear'])->name('inventarios.escanear');
    Route::get('/inventarios/{inventario}/cajas-abiertas', [InventarioController::class, 'cajasAbiertas'])->name('inventarios.cajas');
    Route::get('/inventarios/{inventario}/comparacion', [InventarioController::class, 'comparacion'])->name('inventarios.comparacion');
    Route::get('/inventarios/{inventario}/estado', [InventarioController::class, 'estado'])->name('inventarios.estado');
    Route::post('/inventarios/{inventario}/sync', [InventarioController::class, 'sync'])->middleware('throttle:300,1')->name('inventarios.sync');
    Route::post('/inventarios/{inventario}/finalizar', [InventarioController::class, 'finalizar'])->name('inventarios.finalizar');
    Route::post('/inventarios/{inventario}/aprobar', [InventarioController::class, 'aprobar'])->name('inventarios.aprobar');
    Route::post('/inventarios/{inventario}/observar', [InventarioController::class, 'observar'])->name('inventarios.observar');
    Route::post('/inventarios/{inventario}/reabrir', [InventarioController::class, 'reabrir'])->name('inventarios.reabrir');
    Route::post('/inventarios/{inventario}/anular', [InventarioController::class, 'anular'])->name('inventarios.anular');

    // Ajustes de stock (requieren autorización)
    Route::middleware('permiso:ajustes.autorizar|inventarios.revisar')->get('/ajustes', [AjusteController::class, 'index'])->name('ajustes.index');
    Route::middleware('permiso:ajustes.autorizar')->group(function () {
        Route::post('/ajustes/{ajuste}/aplicar', [AjusteController::class, 'aplicar'])->name('ajustes.aplicar');
        Route::post('/ajustes/{ajuste}/rechazar', [AjusteController::class, 'rechazar'])->name('ajustes.rechazar');
    });

    // Reportes
    Route::middleware('permiso:reportes.generar')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/generar', [ReporteController::class, 'generar'])->name('reportes.generar');
    });

    // Usuarios
    Route::middleware('permiso:usuarios.gestionar')->group(function () {
        Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('/usuarios/nuevo', [UsuarioController::class, 'create'])->name('usuarios.create');
        Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::get('/usuarios/{usuario}/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
        Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
        Route::patch('/usuarios/{usuario}/estado', [UsuarioController::class, 'alternarEstado'])->name('usuarios.estado');
    });

    // Configuración (todos ven su cuenta; solo administradores cambian parámetros)
    Route::get('/configuracion', [ConfiguracionController::class, 'index'])->name('configuracion.index');
    Route::middleware('permiso:configuracion.gestionar')->group(function () {
        Route::put('/configuracion', [ConfiguracionController::class, 'update'])->name('configuracion.update');
        Route::post('/configuracion/backup', [ConfiguracionController::class, 'backup'])->name('configuracion.backup');
        Route::get('/configuracion/backup/{nombre}', [ConfiguracionController::class, 'descargarBackup'])->name('configuracion.backup.descargar');
    });

    Route::middleware('permiso:auditoria.ver')->get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
});
