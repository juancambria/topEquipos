<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('historial', function (Blueprint $table) {
            $table->unsignedBigInteger('factura_detalle_id')->nullable()->after('envio_id');
            $table->unique('factura_detalle_id', 'historial_factura_detalle_unique');
            $table->foreign('factura_detalle_id', 'historial_factura_detalle_fk')
                ->references('idFacturaDet')
                ->on('factura_detalles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('historial', function (Blueprint $table) {
            $table->dropForeign('historial_factura_detalle_fk');
            $table->dropUnique('historial_factura_detalle_unique');
            $table->dropColumn('factura_detalle_id');
        });
    }
};
