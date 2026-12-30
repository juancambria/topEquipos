<?php

namespace Tests\Unit;

use App\Models\Equipo;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EquipoImagenUrlTest extends TestCase
{
    public function test_returns_public_url_for_existing_image_and_normalizes_legacy_path(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('equipos/equipo de prueba.png', 'image');

        $equipo = new Equipo(['imagen' => 'storage/equipos/equipo de prueba.png']);

        $this->assertSame('/storage/equipos/equipo%20de%20prueba.png', $equipo->imagen_url);
    }

    public function test_returns_null_when_image_file_is_missing(): void
    {
        Storage::fake('public');

        $equipo = new Equipo(['imagen' => 'equipos/no-existe.png']);

        $this->assertNull($equipo->imagen_url);
    }

    public function test_resolves_image_path_without_case_sensitivity(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('equipos/Equipo.PNG', 'image');
        Storage::disk('public')->put('EQUIPOS/otro.jpg', 'image');

        $imagenConNombreEnMinuscula = new Equipo(['imagen' => 'equipos/equipo.png']);
        $imagenConDirectorioEnMayuscula = new Equipo(['imagen' => 'equipos/OTRO.JPG']);

        $this->assertSame('/storage/equipos/Equipo.PNG', $imagenConNombreEnMinuscula->imagen_url);
        $this->assertSame('/storage/EQUIPOS/otro.jpg', $imagenConDirectorioEnMayuscula->imagen_url);
    }
}
