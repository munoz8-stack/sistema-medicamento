<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Proceso de inventario físico.
 *   inventarios N─M medicamentos (alcance del conteo)
 *   inventarios 1─N inventario_detalles (uno por presentación + lote)
 *   inventario_detalles 1─N cajas_abiertas
 *   inventarios 1─N escaneos (historial de lecturas; idempotente por uuid)
 *   operaciones_sync: registro idempotente de operaciones enviadas desde el celular (online u offline)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventarios', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('alcance', 20)->default('general')->comment('general | parcial');
            $table->timestamp('fecha_inicio');
            $table->timestamp('fecha_fin')->nullable();
            $table->foreignId('responsable_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 30)->default('en_proceso')->index();
            $table->text('observaciones')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('fecha_revision')->nullable();
            $table->text('observacion_revision')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE inventarios ADD CONSTRAINT inventarios_estado_valido CHECK (estado IN ('en_proceso','pendiente_revision','aprobado','observado','anulado'))");
        DB::statement("ALTER TABLE inventarios ADD CONSTRAINT inventarios_alcance_valido CHECK (alcance IN ('general','parcial'))");

        Schema::create('inventario_medicamento', function (Blueprint $table) {
            $table->foreignId('inventario_id')->constrained('inventarios')->cascadeOnDelete();
            $table->foreignId('medicamento_id')->constrained('medicamentos')->restrictOnDelete();
            $table->primary(['inventario_id', 'medicamento_id']);
        });

        Schema::create('inventario_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventario_id')->constrained('inventarios')->cascadeOnDelete();
            $table->foreignId('presentacion_id')->constrained('presentaciones')->restrictOnDelete();
            $table->foreignId('lote_id')->nullable()->constrained('lotes')->restrictOnDelete();
            $table->unsignedInteger('unidades_por_caja')->comment('Copia histórica de la presentación al momento del conteo');
            $table->unsignedInteger('cajas_cerradas')->default(0);
            $table->unsignedInteger('unidades_abiertas')->default(0);
            $table->unsignedInteger('total_unidades')->default(0);
            $table->integer('stock_registrado')->nullable()->comment('Stock oficial al finalizar el conteo');
            $table->integer('diferencia')->nullable()->comment('total_unidades - stock_registrado');
            $table->timestamps();
        });
        // Un solo renglón por presentación y lote (el lote nulo también cuenta como valor único).
        DB::statement('CREATE UNIQUE INDEX inventario_detalles_unico ON inventario_detalles (inventario_id, presentacion_id, lote_id) NULLS NOT DISTINCT');
        DB::statement('ALTER TABLE inventario_detalles ADD CONSTRAINT inv_det_total_coherente CHECK (total_unidades = cajas_cerradas * unidades_por_caja + unidades_abiertas)');

        Schema::create('cajas_abiertas', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique()->comment('Id. de la operación generado en el celular');
            $table->foreignId('inventario_detalle_id')->constrained('inventario_detalles')->cascadeOnDelete();
            $table->string('identificador', 40);
            $table->unsignedInteger('unidades_restantes');
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['inventario_detalle_id', 'identificador']);
        });

        Schema::create('escaneos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('inventario_id')->nullable()->constrained('inventarios')->cascadeOnDelete();
            $table->foreignId('inventario_detalle_id')->nullable()->constrained('inventario_detalles')->nullOnDelete();
            $table->foreignId('presentacion_id')->nullable()->constrained('presentaciones')->nullOnDelete();
            $table->string('codigo_leido', 64);
            $table->string('formato', 20)->nullable();
            $table->string('resultado', 20)->comment('contado | desconocido | invalido | manual');
            $table->smallInteger('cantidad')->default(1)->comment('+1 lectura, ±n corrección manual');
            $table->boolean('deshecho')->default(false);
            $table->timestamp('deshecho_en')->nullable();
            $table->boolean('offline')->default(false);
            $table->timestamp('escaneado_en');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['inventario_id', 'user_id', 'deshecho']);
        });

        Schema::create('operaciones_sync', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('inventario_id')->nullable()->constrained('inventarios')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->string('estado', 20)->comment('aplicada | rechazada | conflicto');
            $table->string('mensaje', 255)->nullable();
            $table->jsonb('payload')->nullable();
            $table->jsonb('respuesta')->nullable();
            $table->boolean('offline')->default(false);
            $table->timestamp('creada_en_cliente')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operaciones_sync');
        Schema::dropIfExists('escaneos');
        Schema::dropIfExists('cajas_abiertas');
        Schema::dropIfExists('inventario_detalles');
        Schema::dropIfExists('inventario_medicamento');
        Schema::dropIfExists('inventarios');
    }
};
