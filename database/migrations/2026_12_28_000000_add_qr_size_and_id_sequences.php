<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipos', function (Blueprint $table) {
            $table->string('qr_tamano', 10)->nullable()->after('qr_vinculado');
        });
        DB::table('equipos')->whereBetween('id', [1, 1000])->update(['qr_tamano' => 'ambos']);
        DB::table('equipos')->whereBetween('id', [1001, 1999])->update(['qr_tamano' => 'grande']);
        DB::table('equipos')->whereBetween('id', [2000, 2999])->update(['qr_tamano' => 'pequeno']);

        Schema::create('qr_id_sequences', function (Blueprint $table) {
            $table->string('tipo', 10)->primary();
            $table->unsignedInteger('siguiente_id');
            $table->unsignedInteger('limite_id');
            $table->timestamps();
        });

        $now = now();
        DB::table('qr_id_sequences')->insert([
            ['tipo' => 'ambos', 'siguiente_id' => 1, 'limite_id' => 1000, 'created_at' => $now, 'updated_at' => $now],
            ['tipo' => 'grande', 'siguiente_id' => 1001, 'limite_id' => 1999, 'created_at' => $now, 'updated_at' => $now],
            ['tipo' => 'pequeno', 'siguiente_id' => 2000, 'limite_id' => 2999, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_id_sequences');
        Schema::table('equipos', function (Blueprint $table) {
            $table->dropColumn('qr_tamano');
        });
    }
};
