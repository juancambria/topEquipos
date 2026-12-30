<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_codigos', function (Blueprint $table) {
            $table->unsignedInteger('qr_id');
            $table->string('tamano', 10);
            $table->timestamp('registrado_en')->useCurrent();
            $table->primary(['qr_id', 'tamano']);
            $table->index(['tamano', 'qr_id']);
        });

        $rows = [];
        foreach (range(1, 1000) as $id) {
            $rows[] = ['qr_id' => $id, 'tamano' => 'grande'];
            $rows[] = ['qr_id' => $id, 'tamano' => 'pequeno'];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('qr_codigos')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_codigos');
    }
};
