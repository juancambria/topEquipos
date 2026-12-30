<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materiales_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materiales')->cascadeOnDelete();
            $table->foreignId('material_stock_movimiento_id')->nullable()->constrained('materiales_stock_movimientos')->nullOnDelete();
            $table->string('numero_serie', 120);
            $table->date('fecha_compra')->nullable();
            $table->unsignedBigInteger('factura_id')->nullable();
            $table->string('factura_numero', 20)->nullable();
            $table->string('estado', 40)->default('stock');
            $table->timestamps();

            $table->unique('numero_serie', 'materiales_series_numero_unique');
            $table->index(['material_id', 'estado'], 'materiales_series_material_estado_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materiales_series');
    }
};
