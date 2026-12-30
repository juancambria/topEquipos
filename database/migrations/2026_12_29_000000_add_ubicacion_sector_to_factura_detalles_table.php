<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factura_detalles', function (Blueprint $table) {
            $table->unsignedBigInteger('ubicacion_id')->nullable()->after('idCodigoCodigo');
            $table->unsignedBigInteger('sector_id')->nullable()->after('ubicacion_id');

            $table->foreign('ubicacion_id')->references('id')->on('ubicaciones')->nullOnDelete();
            $table->foreign('sector_id')->references('id')->on('sectores')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('factura_detalles', function (Blueprint $table) {
            $table->dropForeign(['ubicacion_id']);
            $table->dropForeign(['sector_id']);
            $table->dropColumn(['ubicacion_id', 'sector_id']);
        });
    }
};
