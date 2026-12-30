<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedido_sucursal_detalles', function (Blueprint $table) {
            $table->string('envio_tipo', 24)->nullable()->after('pedido_sucursal_id');
            $table->unsignedBigInteger('tipo_catalogo_id')->nullable()->after('envio_tipo');
            $table->foreignId('sector_solicitado_id')
                ->nullable()
                ->after('tipo_catalogo_id')
                ->constrained('sectores')
                ->nullOnDelete();
            $table->text('descripcion_solicitada')->nullable()->after('tipo_solicitado');
            $table->text('motivo_pedido')->nullable()->after('cantidad_solicitada');
            $table->string('razon', 30)->nullable()->after('motivo_pedido');
        });
    }

    public function down(): void
    {
        Schema::table('pedido_sucursal_detalles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sector_solicitado_id');
            $table->dropColumn([
                'envio_tipo',
                'tipo_catalogo_id',
                'descripcion_solicitada',
                'motivo_pedido',
                'razon',
            ]);
        });
    }
};
