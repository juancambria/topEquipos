<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_rangos', function (Blueprint $table) {
            $table->id();
            $table->string('tamano', 10);
            $table->unsignedInteger('desde');
            $table->unsignedInteger('hasta');
            $table->timestamps();
            $table->index(['tamano', 'desde', 'hasta']);
        });

        $now = now();
        DB::table('qr_rangos')->insert([
            ['tamano' => 'grande', 'desde' => 1, 'hasta' => 2000, 'created_at' => $now, 'updated_at' => $now],
            ['tamano' => 'pequeno', 'desde' => 1, 'hasta' => 1000, 'created_at' => $now, 'updated_at' => $now],
            ['tamano' => 'pequeno', 'desde' => 2001, 'hasta' => 3000, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('qr_id_sequences')->where('tipo', 'grande')->update([
            'siguiente_id' => 1001,
            'limite_id' => 2000,
            'updated_at' => $now,
        ]);
        DB::table('qr_id_sequences')->where('tipo', 'pequeno')->update([
            'siguiente_id' => 2001,
            'limite_id' => 3000,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_rangos');
    }
};
