<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('envio_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envio_id')->constrained('envios')->cascadeOnDelete();
            $table->string('tipo', 30);
            $table->decimal('cantidad', 18, 4);
            $table->text('detalle');
            $table->foreignId('equipo_id')->nullable()->constrained('equipos')->restrictOnDelete();
            $table->foreignId('material_id')->nullable()->constrained('materiales')->restrictOnDelete();
            $table->timestamps();

            $table->index(['envio_id', 'tipo']);
        });

        Schema::table('materiales_stock_movimientos', function (Blueprint $table) {
            $table->foreignId('envio_id')->nullable()->after('material_id')->constrained('envios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('materiales_stock_movimientos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('envio_id');
        });

        Schema::dropIfExists('envio_detalles');
    }
};
