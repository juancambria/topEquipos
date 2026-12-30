<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envio_detalles', function (Blueprint $table) {
            $table->string('para_utilizar_en', 200)->nullable()->after('detalle');
        });
    }

    public function down(): void
    {
        Schema::table('envio_detalles', function (Blueprint $table) {
            $table->dropColumn('para_utilizar_en');
        });
    }
};
