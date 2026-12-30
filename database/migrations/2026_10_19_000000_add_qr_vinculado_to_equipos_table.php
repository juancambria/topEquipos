<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipos', function (Blueprint $table) {
            $table->boolean('qr_vinculado')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('equipos', fn (Blueprint $table) => $table->dropColumn('qr_vinculado'));
    }
};
