<?php

namespace Tests\Feature;

use App\Models\Factura;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FacturaManoObraSinEquipoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Requiere pdo_sqlite; nunca usa la base real.');
        }

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('proveedores', function (Blueprint $table): void {
            $table->id('idProveedor');
            $table->string('proveedor');
            $table->string('estado')->default('activo');
            $table->timestamps();
        });

        Schema::create('facturas', function (Blueprint $table): void {
            $table->id('idFactura');
            $table->string('numero');
            $table->date('fecha')->nullable();
            $table->unsignedBigInteger('idProveedor');
            $table->decimal('neto', 18, 4)->nullable();
            $table->decimal('iva105', 18, 4)->nullable();
            $table->decimal('iva21', 18, 4)->nullable();
            $table->decimal('porcentajeDto', 18, 4)->nullable();
            $table->decimal('importeDto', 18, 4)->nullable();
            $table->decimal('total', 18, 4)->nullable();
            $table->decimal('cotizacionDolar', 18, 6)->nullable();
            $table->decimal('totalUsd', 18, 4)->nullable();
            $table->text('observacion')->nullable();
            $table->unsignedInteger('idOrdenDeCompra')->nullable();
            $table->unsignedInteger('idPresupuesto')->nullable();
            $table->string('obra', 100)->nullable();
            $table->text('descripcion_contenido')->nullable();
            $table->decimal('porcentajeBonificacion', 18, 4)->nullable();
            $table->decimal('importeBonificacion', 18, 4)->nullable();
            $table->string('pathFoto', 255)->nullable();
            $table->string('nombreFoto', 100)->nullable();
            $table->string('formatoFoto', 3)->nullable();
            $table->string('pathFoto2', 255)->nullable();
            $table->string('nombreFoto2', 100)->nullable();
            $table->string('formatoFoto2', 3)->nullable();
            $table->longText('observacion2')->nullable();
            $table->string('estado')->default('activo');
            $table->timestamps();
            $table->unique(['idProveedor', 'numero']);
        });

        Schema::create('factura_detalles', function (Blueprint $table): void {
            $table->id('idFacturaDet');
            $table->string('concepto', 150)->nullable();
            $table->decimal('cantidad', 18, 4)->nullable();
            $table->decimal('porcentajeIva', 2, 1)->nullable();
            $table->decimal('porcentajeDto', 18, 4)->nullable();
            $table->decimal('precioUnitario', 18, 4)->nullable();
            $table->decimal('subtotal', 18, 4)->nullable();
            $table->string('operacion')->nullable();
            $table->string('de', 50)->nullable();
            $table->unsignedBigInteger('idCodigo')->default(0);
            $table->string('obra', 100)->nullable();
            $table->unsignedTinyInteger('operacionDe')->default(1);
            $table->unsignedTinyInteger('tipoOperacion')->default(1);
            $table->unsignedBigInteger('idCodigoCodigo')->default(0);
            $table->unsignedBigInteger('idFactura');
            $table->unsignedSmallInteger('renglonFactura');
            $table->string('estado')->default('activo');
            $table->timestamps();
        });

        Schema::create('equipos', function (Blueprint $table): void {
            $table->id();
        });

        Http::fake([
            'dolarapi.com/*' => Http::response(['venta' => 1000], 200),
        ]);

        $this->actingAs(new User(['name' => 'Admin', 'email' => 'admin@example.test', 'nivel' => 3]));
    }

    public function test_crea_factura_de_mano_de_obra_sin_destino_ni_equipo_vinculado(): void
    {
        $proveedor = Proveedor::create(['proveedor' => 'Proveedor de prueba']);

        $response = $this->post(route('facturas.crear'), $this->datosFactura($proveedor->idProveedor));

        $response->assertRedirect();
        $this->assertDatabaseHas('factura_detalles', [
            'operacion' => 'mano_obra',
            'de' => null,
            'idCodigoCodigo' => 0,
            'concepto' => 'Repuesto de uso general',
        ]);
    }

    public function test_crea_compra_sin_destino_sin_preparar_altas_de_inventario(): void
    {
        $proveedor = Proveedor::create(['proveedor' => 'Proveedor de prueba']);
        $datos = $this->datosFactura($proveedor->idProveedor);
        $datos['detalles'][0]['operacion'] = 'compra';
        $datos['detalles'][0]['de'] = '';

        $this->postJson(route('facturas.crear'), $datos)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('equiposPorCrear', []);

        $this->assertDatabaseHas('factura_detalles', [
            'operacion' => 'compra',
            'de' => null,
            'idCodigoCodigo' => 0,
            'concepto' => 'Repuesto de uso general',
        ]);
        $this->assertDatabaseCount('equipos', 0);
    }

    public function test_edita_factura_de_mano_de_obra_sin_destino_ni_equipo_vinculado(): void
    {
        $proveedor = Proveedor::create(['proveedor' => 'Proveedor de prueba']);
        $factura = Factura::create([
            'numero' => '12345-12345678',
            'idProveedor' => $proveedor->idProveedor,
        ]);

        $response = $this->put(
            route('facturas.actualizar', $factura->idFactura),
            $this->datosFactura($proveedor->idProveedor)
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('factura_detalles', [
            'idFactura' => $factura->idFactura,
            'operacion' => 'mano_obra',
            'de' => null,
            'idCodigoCodigo' => 0,
            'concepto' => 'Repuesto de uso general',
        ]);
    }

    public function test_mano_de_obra_con_destino_sigue_exigiendo_un_equipo(): void
    {
        $proveedor = Proveedor::create(['proveedor' => 'Proveedor de prueba']);
        $datos = $this->datosFactura($proveedor->idProveedor);
        $datos['detalles'][0]['de'] = 'Equipo';

        $this->post(route('facturas.crear'), $datos)
            ->assertSessionHasErrors('detalles.0.idCodigoCodigo');
    }

    /**
     * @return array<string, mixed>
     */
    private function datosFactura(int $idProveedor): array
    {
        return [
            'numero' => '12345-12345678',
            'idProveedor' => $idProveedor,
            'detalles' => [[
                'operacion' => 'mano_obra',
                'de' => '',
                'cantidad' => 1,
                'concepto' => 'Repuesto de uso general',
                'precioUnitario' => 1250,
                'porcentajeIva' => 21,
                'porcentajeDto' => 0,
                'idCodigoCodigo' => '',
            ]],
        ];
    }
}
