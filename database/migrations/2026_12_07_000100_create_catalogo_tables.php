<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de medicamentos normalizado:
 *   laboratorios 1─N medicamentos 1─N presentaciones 1─N codigos_barras
 *                                         presentaciones 1─N lotes
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laboratorios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150)->unique();
            $table->string('pais', 60)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('medicamentos', function (Blueprint $table) {
            $table->id();
            $table->string('dci', 200)->comment('Denominación común internacional / nombre genérico');
            $table->string('nombre_comercial', 200)->nullable();
            $table->string('concentracion', 100);
            $table->string('forma_farmaceutica', 80);
            $table->string('unidad_medida', 40)->comment('Unidad mínima de dispensación: tableta, cápsula, ampolla...');
            $table->foreignId('laboratorio_id')->nullable()->constrained('laboratorios')->nullOnDelete();
            $table->text('descripcion')->nullable();
            $table->unsignedInteger('stock_minimo')->default(0)->comment('En unidades mínimas');
            $table->boolean('activo')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('dci');
            $table->index('nombre_comercial');
        });

        // Evita registrar dos veces el mismo producto (sin distinguir mayúsculas).
        DB::statement("CREATE UNIQUE INDEX medicamentos_identidad_unique ON medicamentos (lower(dci), lower(concentracion), lower(forma_farmaceutica), lower(coalesce(nombre_comercial, '')))");

        Schema::create('presentaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicamento_id')->constrained('medicamentos')->restrictOnDelete();
            $table->string('descripcion', 150)->comment('Ej.: Caja x 100 tabletas');
            $table->unsignedInteger('unidades_por_caja');
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['medicamento_id', 'descripcion']);
        });

        Schema::create('codigos_barras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presentacion_id')->constrained('presentaciones')->cascadeOnDelete();
            $table->string('codigo', 48)->unique()->comment('GTIN/EAN; único: un código = un producto');
            $table->string('tipo', 20)->default('EAN13');
            $table->boolean('principal')->default(true);
            $table->timestamps();
        });

        Schema::create('lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('presentacion_id')->constrained('presentaciones')->restrictOnDelete();
            $table->string('numero_lote', 60);
            $table->date('fecha_fabricacion')->nullable();
            $table->date('fecha_vencimiento')->index();
            $table->string('estado', 20)->default('activo')->comment('activo | agotado | retirado');
            $table->integer('stock_registrado')->default(0)->comment('Stock oficial en unidades mínimas');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['presentacion_id', 'numero_lote']);
        });

        DB::statement('ALTER TABLE presentaciones ADD CONSTRAINT presentaciones_upc_positivo CHECK (unidades_por_caja > 0)');
        DB::statement('ALTER TABLE lotes ADD CONSTRAINT lotes_stock_no_negativo CHECK (stock_registrado >= 0)');
        DB::statement("ALTER TABLE lotes ADD CONSTRAINT lotes_estado_valido CHECK (estado IN ('activo','agotado','retirado'))");
        DB::statement('ALTER TABLE lotes ADD CONSTRAINT lotes_fechas_validas CHECK (fecha_fabricacion IS NULL OR fecha_fabricacion <= fecha_vencimiento)');
    }

    public function down(): void
    {
        Schema::dropIfExists('lotes');
        Schema::dropIfExists('codigos_barras');
        Schema::dropIfExists('presentaciones');
        Schema::dropIfExists('medicamentos');
        Schema::dropIfExists('laboratorios');
    }
};
