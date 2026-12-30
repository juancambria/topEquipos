<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('puestos')) {
            Schema::create('puestos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ubicacion_id')->constrained('ubicaciones')->restrictOnDelete();
                $table->foreignId('sector_id')->constrained('sectores')->restrictOnDelete();
                $table->string('nombre', 60);
                $table->string('estado', 20)->default('activo');
                $table->timestamps();
                $table->unique(['ubicacion_id', 'sector_id', 'nombre'], 'puestos_ubicacion_sector_nombre_unique');
            });
        }

        Schema::table('equipos', function (Blueprint $table) {
            if (!Schema::hasColumn('equipos', 'puesto_id')) {
                $table->foreignId('puesto_id')->nullable()->after('sector_id')->constrained('puestos')->nullOnDelete();
            }
        });

        Schema::table('LUGARSECTORTIPO', function (Blueprint $table) {
            if (!Schema::hasColumn('LUGARSECTORTIPO', 'CODIGOPUESTO')) {
                $table->unsignedBigInteger('CODIGOPUESTO')->nullable()->after('CODIGOSECTOR');
                $table->foreign('CODIGOPUESTO', 'LST_CODIGOPUESTO_FK')->references('id')->on('puestos')->nullOnDelete();
                $table->index(['CODIGOLUGAR', 'CODIGOSECTOR', 'CODIGOPUESTO'], 'LST_LUGAR_SECTOR_PUESTO_IDX');
            }
        });
    }

    public function down(): void
    {
        Schema::table('LUGARSECTORTIPO', function (Blueprint $table) {
            if (Schema::hasColumn('LUGARSECTORTIPO', 'CODIGOPUESTO')) {
                $table->dropForeign('LST_CODIGOPUESTO_FK');
                $table->dropIndex('LST_LUGAR_SECTOR_PUESTO_IDX');
                $table->dropColumn('CODIGOPUESTO');
            }
        });

        Schema::table('equipos', function (Blueprint $table) {
            if (Schema::hasColumn('equipos', 'puesto_id')) {
                $table->dropForeign(['puesto_id']);
                $table->dropColumn('puesto_id');
            }
        });

        Schema::dropIfExists('puestos');
    }
};
