<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pedidos_sucursal', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->unique()->nullable();
            $table->string('sucursal_codigo', 2);
            $table->foreignId('solicitado_por_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('revisado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 40)->default('Pendiente');
            $table->text('observacion')->nullable();
            $table->text('respuesta_centro')->nullable();
            $table->timestamp('revisado_at')->nullable();
            $table->timestamps();

            $table->index(['sucursal_codigo', 'estado']);
        });

        Schema::create('pedido_sucursal_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_sucursal_id')->constrained('pedidos_sucursal')->cascadeOnDelete();
            $table->string('tipo_solicitado', 180);
            $table->string('para_utilizar_en', 200);
            $table->decimal('cantidad_solicitada', 18, 4);
            $table->decimal('cantidad_aprobada', 18, 4)->nullable();
            $table->decimal('cantidad_despachada', 18, 4)->default(0);
            $table->text('respuesta_centro')->nullable();
            $table->timestamps();

            $table->index('pedido_sucursal_id');
        });

        Schema::table('envios', function (Blueprint $table) {
            $table->foreignId('pedido_sucursal_id')
                ->nullable()
                ->after('user_id')
                ->constrained('pedidos_sucursal')
                ->nullOnDelete();
        });

        Schema::table('envio_detalles', function (Blueprint $table) {
            $table->foreignId('pedido_sucursal_detalle_id')
                ->nullable()
                ->after('envio_id')
                ->constrained('pedido_sucursal_detalles')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('envio_detalles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pedido_sucursal_detalle_id');
        });

        Schema::table('envios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pedido_sucursal_id');
        });

        Schema::dropIfExists('pedido_sucursal_detalles');
        Schema::dropIfExists('pedidos_sucursal');
    }
};
