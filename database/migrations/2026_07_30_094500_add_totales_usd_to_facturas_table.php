<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->decimal('cotizacionDolar', 18, 6)->nullable()->after('total');
            $table->decimal('totalUsd', 18, 4)->nullable()->after('cotizacionDolar');
        });
    }

    public function down(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->dropColumn(['cotizacionDolar', 'totalUsd']);
        });
    }
};
