<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('envios', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique()->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ubicacion_destino_id')->constrained('ubicaciones')->restrictOnDelete();
            $table->foreignId('sector_destino_id')->constrained('sectores')->restrictOnDelete();
            $table->foreignId('puesto_destino_id')->nullable()->constrained('puestos')->nullOnDelete();
            $table->string('para_utilizar_en', 200)->nullable();
            $table->string('solicitado_por', 150)->nullable();
            $table->string('autorizado_por', 150)->nullable();
            $table->text('observacion')->nullable();
            $table->boolean('fragil')->default(false);
            $table->timestamps();
        });

        Schema::create('envio_equipos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('envio_id')->constrained('envios')->cascadeOnDelete();
            $table->foreignId('equipo_id')->constrained('equipos')->restrictOnDelete();
            $table->string('origen_ubicacion')->nullable();
            $table->string('origen_sector')->nullable();
            $table->string('origen_puesto')->nullable();
            $table->timestamps();
            $table->unique(['envio_id', 'equipo_id']);
        });

        Schema::table('historial', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('envio_id')->nullable()->constrained('envios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('historial', function (Blueprint $table) {
            $table->dropConstrainedForeignId('envio_id');
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::dropIfExists('envio_equipos');
        Schema::dropIfExists('envios');
    }
};
