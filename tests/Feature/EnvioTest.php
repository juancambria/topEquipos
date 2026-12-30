<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Models\Material;
use App\Models\PedidoSucursal;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnvioTest extends TestCase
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
            'lexmark.ip' => '',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->integer('nivel')->default(1);
            $table->string('tipo_usuario')->default('persona');
            $table->string('sucursal_codigo', 2)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('ubicaciones', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('codigo')->nullable();
            $table->string('estado')->default('activo');
        });
        Schema::create('sectores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('estado')->default('activo');
        });
        Schema::create('sector_ubicacion', function (Blueprint $table) {
            $table->unsignedBigInteger('ubicacion_id');
            $table->unsignedBigInteger('sector_id');
        });
        Schema::create('puestos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ubicacion_id');
            $table->unsignedBigInteger('sector_id');
            $table->string('nombre');
            $table->string('estado')->default('activo');
            $table->timestamps();
        });
        Schema::create('tipos', function (Blueprint $table) {
            $table->id('idTipo');
            $table->string('nombreTipo');
            $table->string('estado')->default('activo');
        });
        Schema::create('LUGARSECTORTIPO', function (Blueprint $table) {
            $table->unsignedBigInteger('CODIGOLUGAR');
            $table->unsignedBigInteger('CODIGOSECTOR');
            $table->unsignedBigInteger('CODIGOTIPO');
        });
        Schema::create('marcas', function (Blueprint $table) {
            $table->id('idMarca');
            $table->string('marca');
        });
        Schema::create('modelos', function (Blueprint $table) {
            $table->id('idModelo');
            $table->string('modelo');
        });
        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idTipo');
            $table->unsignedBigInteger('idMarca');
            $table->unsignedBigInteger('idModelo');
            $table->string('serie');
            $table->string('estado')->default('activo');
            $table->unsignedBigInteger('ubicacion_id')->nullable();
            $table->unsignedBigInteger('sector_id')->nullable();
            $table->unsignedBigInteger('puesto_id')->nullable();
            $table->timestamps();
        });
        Schema::create('envios', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('pedido_sucursal_id')->nullable();
            $table->unsignedBigInteger('ubicacion_destino_id');
            $table->unsignedBigInteger('sector_destino_id');
            $table->unsignedBigInteger('puesto_destino_id')->nullable();
            $table->string('para_utilizar_en')->nullable();
            $table->string('solicitado_por')->nullable();
            $table->string('autorizado_por')->nullable();
            $table->text('observacion')->nullable();
            $table->boolean('fragil')->default(false);
            $table->string('estado')->default('Confirmado');
            $table->unsignedBigInteger('confirmado_por_user_id')->nullable();
            $table->timestamp('confirmado_at')->nullable();
            $table->timestamps();
        });
        Schema::create('envio_equipos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('envio_id');
            $table->unsignedBigInteger('equipo_id');
            $table->string('origen_ubicacion')->nullable();
            $table->string('origen_sector')->nullable();
            $table->string('origen_puesto')->nullable();
            $table->timestamps();
        });
        Schema::create('envio_detalles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('envio_id');
            $table->unsignedBigInteger('pedido_sucursal_detalle_id')->nullable();
            $table->string('tipo');
            $table->decimal('cantidad', 18, 4);
            $table->text('detalle');
            $table->string('para_utilizar_en', 200)->nullable();
            $table->unsignedBigInteger('equipo_id')->nullable();
            $table->unsignedBigInteger('material_id')->nullable();
            $table->unsignedBigInteger('sector_id')->nullable();
            $table->unsignedBigInteger('puesto_id')->nullable();
            $table->timestamps();
        });
        Schema::create('pedidos_sucursal', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->unique();
            $table->string('sucursal_codigo', 2);
            $table->unsignedBigInteger('solicitado_por_user_id');
            $table->unsignedBigInteger('revisado_por_user_id')->nullable();
            $table->string('estado')->default('Pendiente');
            $table->text('observacion')->nullable();
            $table->text('respuesta_centro')->nullable();
            $table->timestamp('revisado_at')->nullable();
            $table->timestamps();
        });
        Schema::create('pedido_sucursal_detalles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pedido_sucursal_id');
            $table->string('envio_tipo', 24)->nullable();
            $table->unsignedBigInteger('tipo_catalogo_id')->nullable();
            $table->unsignedBigInteger('sector_solicitado_id')->nullable();
            $table->string('tipo_solicitado', 180);
            $table->text('descripcion_solicitada')->nullable();
            $table->string('para_utilizar_en', 200);
            $table->decimal('cantidad_solicitada', 18, 4);
            $table->text('motivo_pedido')->nullable();
            $table->string('razon', 30)->nullable();
            $table->decimal('cantidad_aprobada', 18, 4)->nullable();
            $table->decimal('cantidad_despachada', 18, 4)->default(0);
            $table->text('respuesta_centro')->nullable();
            $table->timestamps();
        });
        Schema::create('materiales_familias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('materiales_marcas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('materiales_modelos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
        });
        Schema::create('materiales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_familia_id')->nullable();
            $table->unsignedBigInteger('material_tipificacion_id')->nullable();
            $table->string('descripcion');
            $table->unsignedBigInteger('material_marca_id')->nullable();
            $table->unsignedBigInteger('material_modelo_id')->nullable();
            $table->decimal('stock', 18, 4)->default(0);
            $table->string('estado')->default('activo');
            $table->timestamps();
        });
        Schema::create('materiales_tipificaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_familia_id')->nullable();
            $table->string('nombre');
            $table->string('estado')->default('activo');
            $table->timestamps();
        });
        Schema::create('materiales_stock_movimientos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('material_id');
            $table->unsignedBigInteger('envio_id')->nullable();
            $table->date('fecha_movimiento')->nullable();
            $table->decimal('cantidad', 18, 4);
            $table->unsignedBigInteger('factura_id')->nullable();
            $table->string('factura_numero')->nullable();
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->string('proveedor_nombre')->nullable();
            $table->decimal('precio_unitario', 18, 4)->nullable();
            $table->string('origen')->default('manual');
            $table->string('observacion')->nullable();
            $table->timestamps();
        });
        Schema::create('historial', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('equipo_id');
            $table->string('accion');
            $table->text('detalle')->nullable();
            $table->text('observacion')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('envio_id')->nullable();
            $table->timestamps();
        });

        DB::table('ubicaciones')->insert([
            ['id' => 1, 'nombre' => 'Origen', 'codigo' => '01', 'estado' => 'activo'],
            ['id' => 2, 'nombre' => 'Destino', 'codigo' => '19', 'estado' => 'activo'],
            ['id' => 3, 'nombre' => 'Centro de Distribución', 'codigo' => '90', 'estado' => 'activo'],
            ['id' => 4, 'nombre' => 'Destino sin confirmación', 'codigo' => '99', 'estado' => 'activo'],
            ['id' => 5, 'nombre' => 'Banda Norte', 'codigo' => '25', 'estado' => 'activo'],
        ]);
        DB::table('sectores')->insert([
            ['id' => 1, 'nombre' => 'Depósito', 'estado' => 'activo'],
            ['id' => 2, 'nombre' => 'San Martín', 'estado' => 'activo'],
            ['id' => 3, 'nombre' => 'Administración', 'estado' => 'activo'],
            ['id' => 4, 'nombre' => 'Centro', 'estado' => 'activo'],
            ['id' => 5, 'nombre' => 'Taller', 'estado' => 'activo'],
            ['id' => 6, 'nombre' => 'Banda Norte', 'estado' => 'activo'],
        ]);
        DB::table('sector_ubicacion')->insert([
            ['ubicacion_id' => 1, 'sector_id' => 1],
            ['ubicacion_id' => 2, 'sector_id' => 2],
            ['ubicacion_id' => 2, 'sector_id' => 3],
            ['ubicacion_id' => 3, 'sector_id' => 4],
            ['ubicacion_id' => 4, 'sector_id' => 5],
            ['ubicacion_id' => 5, 'sector_id' => 6],
        ]);
        DB::table('puestos')->insert([
            'id' => 1,
            'ubicacion_id' => 2,
            'sector_id' => 3,
            'nombre' => 'Oficina',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tipos')->insert(['idTipo' => 1, 'nombreTipo' => 'Impresora']);
        DB::table('LUGARSECTORTIPO')->insert([
            'CODIGOLUGAR' => 2,
            'CODIGOSECTOR' => 2,
            'CODIGOTIPO' => 1,
        ]);
        DB::table('marcas')->insert(['idMarca' => 1, 'marca' => 'Lexmark']);
        DB::table('modelos')->insert(['idModelo' => 1, 'modelo' => 'MX611']);
        DB::table('equipos')->insert([
            'id' => 1,
            'idTipo' => 1,
            'idMarca' => 1,
            'idModelo' => 1,
            'serie' => 'LX-001',
            'estado' => 'activo',
            'ubicacion_id' => 1,
            'sector_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_send_to_a_branch_keeps_equipment_at_origin_until_confirmation(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $user->id = 7;

        $response = $this->actingAs($user)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 2,
            'sector_id' => 2,
            'para_utilizar_en' => 'Administración',
            'solicitado_por' => 'Juan',
            'autorizado_por' => 'María',
            'fragil' => 1,
        ]);

        $envioId = DB::table('envios')->value('id');
        $this->assertSame(1, (int) Equipo::findOrFail(1)->ubicacion_id);
        $this->assertSame(1, (int) Equipo::findOrFail(1)->sector_id);
        $this->assertDatabaseHas('envio_equipos', [
            'envio_id' => $envioId,
            'equipo_id' => 1,
            'origen_ubicacion' => 'Origen',
            'origen_sector' => 'Depósito',
        ]);
        $this->assertDatabaseMissing('historial', ['envio_id' => $envioId]);
        $this->assertDatabaseHas('envios', [
            'id' => $envioId,
            'numero' => '00001-00000001',
            'fragil' => 1,
            'estado' => 'En tránsito',
        ]);

        $response->assertRedirect(route('envios.remito', ['envio' => $envioId]));
        $this->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 4,
            'sector_id' => 5,
        ])->assertSessionHasErrors('equipos');
        $this->assertDatabaseCount('envios', 1);
    }

    public function test_branch_user_confirmation_updates_equipment_and_records_movement(): void
    {
        $operador = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $this->actingAs($operador)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);
        $envioId = (int) DB::table('envios')->value('id');
        $numero = DB::table('envios')->where('id', $envioId)->value('numero');
        $receptor = new User([
            'name' => 'Sucursal San Martín',
            'email' => 'sucursal@example.test',
            'nivel' => 1,
            'tipo_usuario' => 'sucursal',
            'sucursal_codigo' => '19',
        ]);
        $receptor->id = 11;

        $this->actingAs($receptor)
            ->get(route('envios.index', ['vista' => 'recibidos']))
            ->assertOk()
            ->assertSee($numero)
            ->assertSee('1 pendientes de confirmar')
            ->assertSee('envio-pendiente-confirmacion', false)
            ->assertSee('Ver remito');
        $response = $this->actingAs($receptor)->post(route('envios.confirmar', $envioId));

        $response->assertRedirect(route('envios.index', ['vista' => 'recibidos']));
        $this->assertSame(2, (int) Equipo::findOrFail(1)->ubicacion_id);
        $this->assertSame(2, (int) Equipo::findOrFail(1)->sector_id);
        $this->assertDatabaseHas('envios', [
            'id' => $envioId,
            'estado' => 'Confirmado',
            'confirmado_por_user_id' => 11,
        ]);
        $this->assertDatabaseHas('historial', [
            'equipo_id' => 1,
            'accion' => 'MOVIMIENTO',
            'user_id' => 11,
            'envio_id' => $envioId,
        ]);
        $this->actingAs($receptor)
            ->post(route('envios.confirmar', $envioId))
            ->assertSessionHas('warning');
        $this->assertDatabaseCount('historial', 1);

        $this->actingAs($receptor)
            ->get(route('envios.index', ['vista' => 'recibidos']))
            ->assertOk()
            ->assertSee($numero)
            ->assertSee('Confirmado')
            ->assertDontSee('¿Estás seguro de que recibiste este remito?');
    }

    public function test_persona_pending_view_only_contains_remits_to_central_distribution(): void
    {
        $operador = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $this->actingAs($operador)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 3,
            'sector_id' => 4,
        ]);
        $numeroCentral = DB::table('envios')->where('ubicacion_destino_id', 3)->value('numero');
        $this->post(route('envios.store'), [
            'items' => [[
                'tipo' => 'sin_especificar',
                'cantidad' => 1,
                'detalle' => 'Caja sucursal',
            ]],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);
        $numeroSucursal = DB::table('envios')->where('ubicacion_destino_id', 2)->value('numero');

        $persona = new User(['name' => 'Persona', 'email' => 'persona@example.test', 'nivel' => 1, 'tipo_usuario' => 'persona']);
        $this->actingAs($persona)
            ->get(route('envios.index', ['vista' => 'recibidos']))
            ->assertOk()
            ->assertSee($numeroCentral)
            ->assertDontSee($numeroSucursal);

        $this->post(route('envios.confirmar', DB::table('envios')->where('ubicacion_destino_id', 3)->value('id')))
            ->assertRedirect(route('envios.index', ['vista' => 'recibidos']));
        $this->assertSame(3, (int) Equipo::findOrFail(1)->ubicacion_id);
    }

    public function test_non_branch_destination_keeps_immediate_equipment_movement(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);

        $this->actingAs($user)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 4,
            'sector_id' => 5,
        ]);

        $envioId = (int) DB::table('envios')->value('id');
        $this->assertSame(4, (int) Equipo::findOrFail(1)->ubicacion_id);
        $this->assertDatabaseHas('envios', ['id' => $envioId, 'estado' => 'Confirmado']);
        $this->assertDatabaseHas('historial', ['envio_id' => $envioId, 'equipo_id' => 1]);
    }

    public function test_destination_code_25_requires_confirmation(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);

        $this->actingAs($user)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 5,
            'sector_id' => 6,
        ]);

        $envioId = (int) DB::table('envios')->value('id');
        $this->assertSame(1, (int) Equipo::findOrFail(1)->ubicacion_id);
        $this->assertDatabaseHas('envios', [
            'id' => $envioId,
            'estado' => 'En tránsito',
        ]);
        $this->assertDatabaseMissing('historial', ['envio_id' => $envioId]);
    }

    public function test_branch_user_cannot_create_a_remit_directly(): void
    {
        $sucursal = new User([
            'name' => 'Sucursal Sabattini',
            'email' => 'sucursal@example.test',
            'nivel' => 1,
            'tipo_usuario' => 'sucursal',
            'sucursal_codigo' => '01',
        ]);
        $sucursal->id = 12;

        $this->actingAs($sucursal)->get(route('envios.create'))->assertForbidden();
        $this->actingAs($sucursal)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 3,
            'sector_id' => 4,
        ])->assertForbidden();

        $this->assertDatabaseCount('envios', 0);
    }

    public function test_branch_request_can_be_approved_dispatched_and_received_with_a_linked_remit(): void
    {
        DB::table('users')->insert([
            ['id' => 12, 'name' => 'Sucursal San Martín', 'email' => 'sucursal@example.test', 'tipo_usuario' => 'sucursal', 'nivel' => 1, 'sucursal_codigo' => '19', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 13, 'name' => 'Centro', 'email' => 'centro@example.test', 'tipo_usuario' => 'persona', 'nivel' => 3, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 14, 'name' => 'Recepción Centro', 'email' => 'recepcion@example.test', 'tipo_usuario' => 'persona', 'nivel' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $sucursal = new User([
            'name' => 'Sucursal San Martín',
            'email' => 'sucursal@example.test',
            'nivel' => 1,
            'tipo_usuario' => 'sucursal',
            'sucursal_codigo' => '19',
        ]);
        $sucursal->id = 12;

        $this->actingAs($sucursal)
            ->get(route('pedidos-sucursal.create'))
            ->assertOk()
            ->assertSee('TIPO')
            ->assertSee('MOTIVO DEL PEDIDO')
            ->assertDontSee('LX-001');

        $this->actingAs($sucursal)->post(route('pedidos-sucursal.store'), [
            'items' => [[
                'envio' => 'equipo',
                'tipo_catalogo_id' => 1,
                'sector_id' => 3,
                'descripcion' => 'Impresora láser',
                'cantidad_solicitada' => 2,
                'motivo_pedido' => 'Atención al público',
                'razon' => 'Reemplazo',
            ]],
        ])->assertSessionHasErrors('items.0.sector_id');

        $this->actingAs($sucursal)->post(route('pedidos-sucursal.store'), [
            'items' => [[
                'envio' => 'equipo',
                'tipo_catalogo_id' => 1,
                'sector_id' => 2,
                'descripcion' => 'Impresora láser',
                'cantidad_solicitada' => 2,
                'motivo_pedido' => 'Atención al público',
                'razon' => 'Reemplazo',
            ]],
            'observacion' => 'Necesario para la atención al público',
        ])->assertRedirect();

        $pedidoId = (int) DB::table('pedidos_sucursal')->value('id');
        $detalleId = (int) DB::table('pedido_sucursal_detalles')->value('id');
        $this->assertDatabaseHas('pedidos_sucursal', [
            'id' => $pedidoId,
            'sucursal_codigo' => '19',
            'solicitado_por_user_id' => 12,
            'estado' => PedidoSucursal::ESTADO_PENDIENTE,
        ]);
        $this->assertDatabaseHas('pedido_sucursal_detalles', [
            'id' => $detalleId,
            'envio_tipo' => 'equipo',
            'tipo_catalogo_id' => 1,
            'sector_solicitado_id' => 2,
            'tipo_solicitado' => 'Impresora',
            'descripcion_solicitada' => 'Impresora láser',
            'para_utilizar_en' => 'San Martín',
            'cantidad_solicitada' => 2,
            'motivo_pedido' => 'Atención al público',
            'razon' => 'Reemplazo',
        ]);

        $centro = new User([
            'name' => 'Centro',
            'email' => 'centro@example.test',
            'nivel' => 3,
            'tipo_usuario' => 'persona',
        ]);
        $centro->id = 13;
        $this->actingAs($centro)->post(route('pedidos-sucursal.resolver', $pedidoId), [
            'decision' => 'aprobar',
            'cantidades' => [$detalleId => 2],
            'respuesta_centro' => 'Preparado',
        ])->assertRedirect();
        $this->assertDatabaseHas('pedidos_sucursal', [
            'id' => $pedidoId,
            'estado' => PedidoSucursal::ESTADO_APROBADO,
            'revisado_por_user_id' => 13,
        ]);

        $this->actingAs($centro)->post(route('pedidos-sucursal.despachar', $pedidoId))
            ->assertRedirect(route('envios.create', ['pedido' => $pedidoId]));
        $this->actingAs($centro)->get(route('envios.create', ['pedido' => $pedidoId]))
            ->assertOk()
            ->assertSee('Impresora - Impresora láser')
            ->assertSee('San Martín');

        $respuestaDespacho = $this->actingAs($centro)->post(route('envios.store'), [
            'pedido_sucursal_id' => $pedidoId,
            'items' => [[
                'tipo' => 'sin_especificar',
                'cantidad' => 2,
                'detalle' => 'IMPRESORA',
                'para_utilizar_en' => 'Mesa de entrada',
                'sector_id' => 2,
                'pedido_sucursal_detalle_id' => $detalleId,
            ]],
            'ubicacion_id' => 2,
        ]);

        $envioId = (int) DB::table('envios')->value('id');
        $respuestaDespacho->assertRedirect(route('envios.remito', ['envio' => $envioId]));
        $this->assertDatabaseHas('envios', [
            'id' => $envioId,
            'pedido_sucursal_id' => $pedidoId,
            'ubicacion_destino_id' => 2,
            'estado' => 'En tránsito',
        ]);
        $this->assertDatabaseHas('envio_detalles', [
            'envio_id' => $envioId,
            'pedido_sucursal_detalle_id' => $detalleId,
            'cantidad' => 2,
        ]);
        $this->assertDatabaseHas('pedido_sucursal_detalles', [
            'id' => $detalleId,
            'cantidad_despachada' => 2,
        ]);
        $this->assertDatabaseHas('pedidos_sucursal', [
            'id' => $pedidoId,
            'estado' => PedidoSucursal::ESTADO_DESPACHADO,
        ]);

        $this->actingAs($sucursal)
            ->get(route('envios.remito', $envioId))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $recepcion = new User([
            'name' => 'Recepción Centro',
            'email' => 'recepcion@example.test',
            'nivel' => 2,
            'tipo_usuario' => 'persona',
        ]);
        $recepcion->id = 14;
        $this->actingAs($recepcion)
            ->get(route('envios.index', ['vista' => 'recibidos']))
            ->assertOk()
            ->assertSee('00001-00000001');
        $this->actingAs($recepcion)->post(route('envios.confirmar', $envioId))
            ->assertRedirect(route('envios.index', ['vista' => 'recibidos']));
        $this->assertDatabaseHas('pedidos_sucursal', [
            'id' => $pedidoId,
            'estado' => PedidoSucursal::ESTADO_RECIBIDO,
        ]);
        $this->actingAs($sucursal)->post(route('envios.confirmar', $envioId))
            ->assertSessionHas('warning');
    }

    public function test_branch_user_cannot_confirm_a_remit_for_another_branch(): void
    {
        $operador = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $this->actingAs($operador)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);
        $envioId = (int) DB::table('envios')->value('id');
        $receptor = new User([
            'name' => 'Otra sucursal',
            'email' => 'otra@example.test',
            'nivel' => 1,
            'tipo_usuario' => 'sucursal',
            'sucursal_codigo' => '01',
        ]);

        $this->actingAs($receptor)->post(route('envios.confirmar', $envioId))->assertForbidden();
        $this->assertSame(1, (int) Equipo::findOrFail(1)->ubicacion_id);
        $this->assertDatabaseHas('envios', ['id' => $envioId, 'estado' => 'En tránsito']);
    }

    public function test_invalid_sector_does_not_move_equipment_or_create_history(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $response = $this->actingAs($user)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 2,
            'sector_id' => 1,
        ]);

        $response->assertSessionHasErrors('sector_id');
        $this->assertSame(1, (int) Equipo::findOrFail(1)->ubicacion_id);
        $this->assertDatabaseCount('envios', 0);
        $this->assertDatabaseCount('historial', 0);
    }

    public function test_user_can_generate_a4_remit_pdf_for_a_saved_shipment(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $response = $this->actingAs($user)->post(route('envios.store'), [
            'equipos' => [1],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);
        $envioId = DB::table('envios')->value('id');
        $response->assertRedirect(route('envios.remito', ['envio' => $envioId]));

        $this->get(route('envios.remito', $envioId))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('%PDF', false);

        $this->get(route('envios.index', ['vista' => 'enviados']))
            ->assertOk()
            ->assertSee(route('envios.remito', ['envio' => $envioId, 'reimpresion' => 1]), false)
            ->assertSee('target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('action="' . route('envios.reimprimir', $envioId) . '" target="_blank"', false);

        $this->actingAs($user)->get(route('envios.create'))
            ->assertOk()
            ->assertSee('id="formEnvio" target="_blank" rel="noopener"', false);
        $this->actingAs($user)->post(route('envios.reimprimir', $envioId))
            ->assertRedirect(route('envios.remito', ['envio' => $envioId, 'reimpresion' => 1]));
    }

    public function test_sending_a_material_decrements_stock_and_records_a_negative_stock_movement(): void
    {
        $material = Material::create([
            'descripcion' => 'Toner negro',
            'stock' => 5,
            'estado' => 'activo',
        ]);
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);

        $response = $this->actingAs($user)->post(route('envios.store'), [
            'items' => [[
                'tipo' => 'material',
                'cantidad' => 2,
                'material_id' => $material->id,
            ]],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);

        $envioId = DB::table('envios')->value('id');
        $this->assertSame(3.0, (float) Material::findOrFail($material->id)->stock);
        $this->assertDatabaseHas('materiales_stock_movimientos', [
            'material_id' => $material->id,
            'envio_id' => $envioId,
            'cantidad' => -2,
            'origen' => 'remito',
        ]);
        $this->assertDatabaseHas('envio_detalles', [
            'envio_id' => $envioId,
            'tipo' => 'material',
            'cantidad' => 2,
            'material_id' => $material->id,
        ]);
        $response->assertRedirect(route('envios.remito', ['envio' => $envioId]));
    }

    public function test_insufficient_material_stock_does_not_create_a_remit_or_stock_movement(): void
    {
        $material = Material::create([
            'descripcion' => 'Toner negro',
            'stock' => 1,
            'estado' => 'activo',
        ]);
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);

        $response = $this->actingAs($user)->post(route('envios.store'), [
            'items' => [[
                'tipo' => 'material',
                'cantidad' => 2,
                'material_id' => $material->id,
            ]],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertSame(1.0, (float) Material::findOrFail($material->id)->stock);
        $this->assertDatabaseCount('envios', 0);
        $this->assertDatabaseCount('materiales_stock_movimientos', 0);
    }

    public function test_creating_a_remit_allows_an_unclassified_item_with_its_own_detail(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $response = $this->actingAs($user)->post(route('envios.store'), [
            'items' => [[
                'tipo' => 'sin_especificar',
                'cantidad' => 3,
                'detalle' => 'Cajas de archivo',
            ]],
            'ubicacion_id' => 2,
            'sector_id' => 2,
        ]);

        $envioId = DB::table('envios')->value('id');
        $this->assertDatabaseHas('envio_detalles', [
            'envio_id' => $envioId,
            'tipo' => 'sin_especificar',
            'cantidad' => 3,
            'detalle' => 'Cajas de archivo',
        ]);
        $response->assertRedirect(route('envios.remito', ['envio' => $envioId]));
    }

    public function test_remit_items_can_have_different_sectors_and_posts_with_one_shared_location(): void
    {
        $user = new User(['name' => 'Operador', 'email' => 'operador@example.test', 'nivel' => 1]);
        $response = $this->actingAs($user)->post(route('envios.store'), [
            'items' => [
                [
                    'tipo' => 'equipo',
                    'cantidad' => 1,
                    'equipo_id' => 1,
                    'sector_id' => 2,
                    'para_utilizar_en' => 'Sala de reuniones',
                ],
                [
                    'tipo' => 'sin_especificar',
                    'cantidad' => 2,
                    'detalle' => 'Cajas de archivo',
                    'sector_id' => 3,
                    'puesto_id' => 1,
                    'para_utilizar_en' => 'Archivo central',
                ],
            ],
            'ubicacion_id' => 2,
        ]);

        $envioId = DB::table('envios')->value('id');
        $this->assertSame(1, (int) Equipo::findOrFail(1)->sector_id);
        $this->assertDatabaseHas('envio_detalles', [
            'envio_id' => $envioId,
            'tipo' => 'equipo',
            'sector_id' => 2,
            'puesto_id' => null,
            'para_utilizar_en' => 'Sala de reuniones',
        ]);
        $this->assertDatabaseHas('envio_detalles', [
            'envio_id' => $envioId,
            'tipo' => 'sin_especificar',
            'sector_id' => 3,
            'puesto_id' => 1,
            'para_utilizar_en' => 'Archivo central',
        ]);
        $response->assertRedirect(route('envios.remito', ['envio' => $envioId]));
    }
}
