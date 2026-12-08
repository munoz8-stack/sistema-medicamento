<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock oficial, ajustes autorizados, auditoría y configuración.
 * El stock de un lote solo cambia mediante un registro en movimientos_stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustes_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventario_id')->constrained('inventarios')->restrictOnDelete();
            $table->foreignId('inventario_detalle_id')->constrained('inventario_detalles')->restrictOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->integer('stock_sistema')->comment('Stock oficial al aprobar el inventario');
            $table->integer('stock_fisico');
            $table->integer('diferencia');
            $table->string('estado', 20)->default('pendiente')->index();
            $table->text('motivo')->nullable();
            $table->foreignId('solicitado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelto_en')->nullable();
            $table->timestamps();

            $table->unique('inventario_detalle_id');
        });
        DB::statement("ALTER TABLE ajustes_stock ADD CONSTRAINT ajustes_estado_valido CHECK (estado IN ('pendiente','aplicado','rechazado'))");

        Schema::create('movimientos_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_id')->constrained('lotes')->restrictOnDelete();
            $table->string('tipo', 20)->comment('inicial | ingreso | salida | ajuste');
            $table->integer('cantidad')->comment('Con signo: + ingresa, - sale');
            $table->integer('stock_anterior');
            $table->integer('stock_resultante');
            $table->string('documento', 80)->nullable()->comment('Guía, PECOSA, receta u otro sustento');
            $table->text('motivo')->nullable();
            $table->foreignId('ajuste_id')->nullable()->constrained('ajustes_stock')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['lote_id', 'created_at']);
        });
        DB::statement("ALTER TABLE movimientos_stock ADD CONSTRAINT movimientos_tipo_valido CHECK (tipo IN ('inicial','ingreso','salida','ajuste'))");
        DB::statement('ALTER TABLE movimientos_stock ADD CONSTRAINT movimientos_resultado_coherente CHECK (stock_resultante = stock_anterior + cantidad AND stock_resultante >= 0)');

        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('accion', 60)->index();
            $table->string('entidad', 60)->nullable();
            $table->unsignedBigInteger('entidad_id')->nullable();
            $table->string('descripcion', 255)->nullable();
            $table->jsonb('datos_anteriores')->nullable();
            $table->jsonb('datos_nuevos')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['entidad', 'entidad_id']);
        });

        Schema::create('configuraciones', function (Blueprint $table) {
            $table->string('clave', 60)->primary();
            $table->text('valor')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones');
        Schema::dropIfExists('auditoria');
        Schema::dropIfExists('movimientos_stock');
        Schema::dropIfExists('ajustes_stock');
    }
};
