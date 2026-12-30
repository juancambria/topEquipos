<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MobileQrTest extends TestCase
{
    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile Safari';
    private const PC = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/130.0 Safari/537.36';

    public function test_phone_login_reuses_the_original_view_with_only_mobile_sizing(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)->get('/login')
            ->assertOk()->assertViewIs('auth.login')->assertSee('mobile-qr.css');
        $this->withHeader('User-Agent', self::PC)->get('/login')
            ->assertOk()->assertViewIs('auth.login')->assertDontSee('mobile-qr.css');
    }

    public function test_authenticated_phones_are_sent_to_qr_and_desktop_keeps_its_dashboard(): void
    {
        $this->actingAs(new User(['name' => 'Operador', 'email' => 'operator@example.test', 'nivel' => 3]));
        foreach ([self::IPHONE, 'Mozilla/5.0 (Linux; Android 15) Chrome/130 Mobile Safari/537.36'] as $agent) {
            $this->withHeader('User-Agent', $agent)->get('/')->assertRedirect(route('mobile.qr'));
            $this->get('/dashboard')->assertRedirect(route('mobile.qr'));
            $this->get('/equipos')->assertRedirect(route('mobile.qr'));
            $this->get('/movil')->assertOk()->assertViewIs('mobile.home')->assertSee('dashboard.css')->assertSee('Vinculación QR');
        }
        $this->withHeader('User-Agent', self::PC)->get('/')->assertRedirect(route('dashboard'));
        $this->get('/movil')->assertOk()->assertViewIs('mobile.home');
    }

    public function test_mobile_json_calls_are_not_redirected_and_guests_cannot_read_the_listing(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)->get('/movil')->assertRedirect(route('login'));
        $this->getJson('/movil/vinculacion-qr')->assertUnauthorized();
        $this->actingAs(new User(['name' => 'Operador', 'email' => 'operator@example.test', 'nivel' => 3]));
        $this->postJson(route('equipos.vinculacionQr.consultar'), ['codigo' => ' 000025 '])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
    }

    private function sqlite(): void
    {
        if (! in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('Requiere pdo_sqlite; no usa la base real.');
        }
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
    }

    public function test_successful_login_redirects_only_the_phone_to_the_mobile_interface(): void
    {
        $this->sqlite();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->unsignedTinyInteger('nivel')->default(1);
            $table->rememberToken();
            $table->timestamps();
        });
        User::create(['name' => 'Operador', 'email' => 'operator@example.test', 'password' => Hash::make('test-password'), 'nivel' => 3]);
        $credentials = ['email' => 'operator@example.test', 'password' => 'test-password'];
        $this->withHeader('User-Agent', self::IPHONE)->post('/login', $credentials)->assertRedirect(route('mobile.qr'));
        $this->post('/logout')->assertRedirect(route('login'));
        $this->withHeader('User-Agent', self::PC)->post('/login', $credentials)->assertRedirect(route('dashboard'));
    }

    public function test_mobile_qr_screen_only_shows_camera_and_manual_lookup_while_desktop_keeps_listing(): void
    {
        $this->sqlite();
        Schema::create('tipos', function (Blueprint $table) {
            $table->id('idTipo');
            $table->string('nombreTipo');
        });
        Schema::create('equipos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('idTipo');
            $table->string('serie');
            $table->string('estado');
            $table->string('imagen')->nullable();
            $table->string('numeroFactura')->nullable();
            $table->boolean('qr_vinculado')->default(false);
        });
        DB::table('tipos')->insert(['idTipo' => 1, 'nombreTipo' => 'Notebook']);
        for ($id = 1; $id <= 35; $id++) {
            DB::table('equipos')->insert(['id' => $id, 'idTipo' => 1, 'serie' => 'SERIE-'.$id, 'estado' => 'activo']);
        }
        $this->actingAs(new User(['name' => 'Operador', 'email' => 'operator@example.test', 'nivel' => 3]));
        $this->withHeader('User-Agent', self::IPHONE)->get('/movil/vinculacion-qr')
            ->assertOk()->assertViewIs('equipos.vinculacion-qr')
            ->assertSee('mobile-qr.css')->assertSee('dashboard.css')
            ->assertSee('js/vinculacion-qr.js')->assertSee('Escanear con cámara')->assertSee('Código manual')
            ->assertSee('qrEscanear')->assertSee('qrManual')
            ->assertSee('qrConfirmar')->assertSee('qrFicha')->assertSee('Inicio')
            ->assertDontSee('qrFiltros')->assertDontSee('qrTabla')->assertDontSee('data-counter')
            ->assertDontSee('SERIE-1')->assertDontSee('Volver al inicio')->assertDontSee('js/mobile-qr.js');
        $this->withHeader('User-Agent', self::PC)->get('/equipos/vinculacion-qr?buscar=SERIE-25')
            ->assertOk()->assertSee('SERIE-25')->assertDontSee('SERIE-24');
        $this->getJson('/equipos/vinculacion-qr?page=2')->assertOk()
            ->assertJsonPath('contadores.total', 35)->assertSee('SERIE-35');
        $this->get('/equipos/vinculacion-qr?buscar=SERIE-25')
            ->assertOk()->assertSee('SERIE-25');
        $this->withHeader('User-Agent', self::PC)->get('/equipos/vinculacion-qr')
            ->assertOk()->assertViewIs('equipos.vinculacion-qr')->assertDontSee('mobile-qr.css')
            ->assertSee('Volver a Equipos')->assertSee('qrFiltros')->assertSee('qrTabla')->assertSee('data-counter');
        $this->assertSame(0, DB::table('equipos')->where('qr_vinculado', true)->count());
    }
}
