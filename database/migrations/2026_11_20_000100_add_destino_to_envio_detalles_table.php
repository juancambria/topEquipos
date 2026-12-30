<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envio_detalles', function (Blueprint $table) {
            $table->foreignId('sector_id')->nullable()->after('detalle')->constrained('sectores')->restrictOnDelete();
            $table->foreignId('puesto_id')->nullable()->after('sector_id')->constrained('puestos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('envio_detalles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('puesto_id');
            $table->dropConstrainedForeignId('sector_id');
        });
    }
};
