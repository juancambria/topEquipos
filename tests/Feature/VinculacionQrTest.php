<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VinculacionQrTest extends TestCase
{
    private function authenticated(): void
    {
        $this->actingAs(new User(['name' => 'Operador', 'email' => 'qr@example.test', 'nivel' => 3]));
    }

    private function database(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Las pruebas de integración requieren pdo_sqlite; nunca usan la base real.');
        }
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('tipos', function (Blueprint $table) {
            $table->id('idTipo');
            $table->string('nombreTipo');
        });
        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idTipo')->nullable();
            $table->string('serie');
            $table->string('numeroFactura')->nullable();
            $table->string('estado')->default('activo');
            $table->string('imagen')->nullable();
            $table->timestamps();
        });
        $migration = require database_path('migrations/2026_10_19_000000_add_qr_vinculado_to_equipos_table.php');
        $migration->up();
        DB::table('tipos')->insert(['idTipo' => 1, 'nombreTipo' => 'Computadora']);
        foreach ([1, 25] as $id) {
            DB::table('equipos')->insert(['id' => $id, 'serie' => "PC-{$id}", 'idTipo' => 1, 'estado' => $id === 25 ? 'baja' : 'activo']);
        }
    }

    public static function invalidCodes(): array
    {
        return array_map(fn ($codigo) => [$codigo], ['ABC123', '12345', '000000', '1234567', '-00001', 'https://example.com', ' 000025 ', "000025\n", '１２３４５６', 25, ['000025'], null]);
    }

    #[DataProvider('invalidCodes')]
    public function test_invalid_codes_are_rejected_by_both_operations(mixed $codigo): void
    {
        $this->authenticated();
        foreach (['consultar', 'confirmar'] as $action) {
            $this->postJson(route("equipos.vinculacionQr.{$action}"), ['codigo' => $codigo])
                ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        }
    }

    public function test_guests_cannot_access_qr_operations(): void
    {
        $this->get(route('equipos.vinculacionQr'))->assertRedirect(route('login'));
        foreach (['consultar', 'confirmar'] as $action) {
            $this->postJson(route("equipos.vinculacionQr.{$action}"), ['codigo' => '000025'])->assertUnauthorized();
        }
    }

    public function test_lookup_does_not_link_and_confirmation_is_idempotent(): void
    {
        $this->database();
        $this->authenticated();
        foreach (['000001' => 1, '000025' => 25] as $codigo => $id) {
            $this->postJson(route('equipos.vinculacionQr.consultar'), ['codigo' => (string) $codigo])
                ->assertOk()->assertJson(['id' => $id, 'vinculado' => false]);
            $this->assertFalse(Equipo::findOrFail($id)->qr_vinculado);
        }
        $this->postJson(route('equipos.vinculacionQr.confirmar'), ['codigo' => '000025'])
            ->assertOk()->assertJson(['vinculado' => true, 'contadores' => ['total' => 2, 'vinculados' => 1, 'sin_vincular' => 1]]);
        $timestamp = Equipo::findOrFail(25)->updated_at;
        $this->postJson(route('equipos.vinculacionQr.confirmar'), ['codigo' => '000025'])
            ->assertOk()->assertJson(['message' => 'Este equipo ya tiene su código QR vinculado.']);
        $this->assertEquals($timestamp, Equipo::findOrFail(25)->updated_at);
        $this->postJson(route('equipos.vinculacionQr.consultar'), ['codigo' => '000025'])->assertOk()->assertJson(['vinculado' => true]);
    }

    public function test_missing_equipment_is_never_created(): void
    {
        $this->database();
        $this->authenticated();
        foreach (['consultar', 'confirmar'] as $action) {
            $this->postJson(route("equipos.vinculacionQr.{$action}"), ['codigo' => '999999'])
                ->assertNotFound()->assertJson(['codigo' => '999999', 'message' => 'No existe ningún equipo registrado con el ID 999999.']);
        }
        $this->assertSame(2, Equipo::count());
    }

    public function test_listing_includes_inactive_equipment_and_filters_link_state(): void
    {
        $this->database();
        $this->authenticated();
        $this->get(route('equipos.vinculacionQr'))->assertOk()->assertSee('PC-25')->assertSee('PC-1');
        Equipo::whereKey(25)->update(['qr_vinculado' => true]);
        $this->getJson(route('equipos.vinculacionQr', ['vinculacion' => '1']))->assertOk()
            ->assertJsonPath('contadores.vinculados', 1)->assertSee('PC-25')->assertDontSee('PC-1');
        $this->get(route('equipos.vinculacionQr', ['desde' => 25, 'hasta' => 25, 'tipo' => 1, 'buscar' => 'PC-25']))
            ->assertOk()->assertSee('PC-25')->assertDontSee('PC-1');
    }

    public function test_public_detail_remains_accessible_without_authentication(): void
    {
        $this->database();
        $this->get('/equipo/25')->assertOk()->assertSee('PC-25')->assertSee('Detalle del equipo')->assertSee('IMAGEN');
    }

    public function test_legacy_print_endpoints_are_disabled(): void
    {
        $this->authenticated();
        $this->get('/equipos/imprimir-qr')->assertRedirect(route('equipos.vinculacionQr'));
        $this->postJson('/equipos/imprimir-qr/lote', ['ids' => [25]])->assertNotFound();
        $this->postJson('/equipos/25/imprimir-qr')->assertNotFound();
    }
}
