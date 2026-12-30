<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SucursalUsuarioTest extends TestCase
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedTinyInteger('nivel')->default(1);
            $table->string('tipo_usuario')->default('persona');
            $table->string('sucursal_codigo', 2)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('ubicaciones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->nullable();
        });
        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ubicacion_id')->nullable();
        });
    }

    public function test_branch_user_is_created_at_level_one_with_the_selected_branch(): void
    {
        $admin = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password-admin',
            'nivel' => 3,
        ]);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Sucursal Sabattini',
            'email' => 'sucursal@example.test',
            'password' => 'password-sucursal',
            'password_confirmation' => 'password-sucursal',
            'tipo_usuario' => 'sucursal',
            'sucursal_codigo' => '01',
            'nivel' => 3,
        ])->assertRedirect(route('usuarios.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'sucursal@example.test',
            'nivel' => 1,
            'tipo_usuario' => 'sucursal',
            'sucursal_codigo' => '01',
        ]);
    }

    public function test_person_user_keeps_the_selected_access_level(): void
    {
        $admin = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password-admin',
            'nivel' => 3,
        ]);

        $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Persona',
            'email' => 'persona@example.test',
            'password' => 'password-persona',
            'password_confirmation' => 'password-persona',
            'tipo_usuario' => 'persona',
            'nivel' => 2,
        ])->assertRedirect(route('usuarios.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'persona@example.test',
            'nivel' => 2,
            'tipo_usuario' => 'persona',
            'sucursal_codigo' => null,
        ]);
    }

    public function test_users_can_be_created_and_updated_through_the_json_interface(): void
    {
        $admin = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password-admin',
            'nivel' => 3,
        ]);

        $created = $this->actingAs($admin)->postJson(route('usuarios.store'), [
            'name' => 'Usuario nuevo',
            'email' => 'nuevo@example.test',
            'password' => 'password-nuevo',
            'password_confirmation' => 'password-nuevo',
            'tipo_usuario' => 'persona',
            'nivel' => 2,
        ])->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('usuario.email', 'nuevo@example.test');

        $userId = $created->json('usuario.id');

        $this->putJson(route('usuarios.update', $userId), [
            'name' => 'Usuario actualizado',
            'email' => 'actualizado@example.test',
            'tipo_usuario' => 'persona',
            'nivel' => 3,
            'password' => '',
            'password_confirmation' => '',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('usuario.name', 'Usuario actualizado');

        $this->assertDatabaseHas('users', [
            'id' => $userId,
            'email' => 'actualizado@example.test',
            'nivel' => 3,
        ]);
    }

    public function test_users_can_be_deleted_but_the_authenticated_user_cannot_delete_itself(): void
    {
        $admin = User::create([
            'name' => 'Administrador',
            'email' => 'admin@example.test',
            'password' => 'password-admin',
            'nivel' => 3,
        ]);
        $user = User::create([
            'name' => 'Usuario a eliminar',
            'email' => 'eliminar@example.test',
            'password' => 'password-usuario',
            'nivel' => 1,
        ]);

        $this->actingAs($admin)->deleteJson(route('usuarios.destroy', $admin))
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->deleteJson(route('usuarios.destroy', $user))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_equipment_query_only_returns_the_assigned_branch_for_branch_users(): void
    {
        DB::table('ubicaciones')->insert([
            ['id' => 1, 'codigo' => '01'],
            ['id' => 2, 'codigo' => '25'],
        ]);
        DB::table('equipos')->insert([
            ['id' => 1, 'ubicacion_id' => 2],
            ['id' => 2, 'ubicacion_id' => 1],
            ['id' => 3, 'ubicacion_id' => null],
        ]);

        $sucursal = new User(['tipo_usuario' => 'sucursal', 'sucursal_codigo' => '01']);
        $persona = new User(['tipo_usuario' => 'persona']);

        $this->assertSame(
            [2],
            Equipo::query()->visiblesPara($sucursal)->orderBy('id')->pluck('id')->all()
        );
        $this->assertSame(
            [1, 2, 3],
            Equipo::query()->visiblesPara($persona)->orderBy('id')->pluck('id')->all()
        );
    }
}
