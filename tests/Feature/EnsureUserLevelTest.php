<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserLevel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EnsureUserLevelTest extends TestCase
{
    public function test_level_one_is_limited_to_equipment_and_shipment_routes(): void
    {
        $this->assertAllowed(1, 'GET', 'equipos.index');
        $this->assertAllowed(1, 'GET', 'envios.index');
        $this->assertAllowed(1, 'POST', 'envios.store');
        $this->assertAllowed(1, 'GET', 'envios.pendientes');
        $this->assertAllowed(1, 'POST', 'envios.confirmar');
        $this->assertAllowed(1, 'GET', 'dashboard');
        $this->assertDenied(1, 'GET', 'historial.index');
        $this->assertDenied(1, 'GET', 'facturas.index');
    }

    public function test_level_two_can_only_read_the_authorized_sections(): void
    {
        $this->assertAllowed(2, 'GET', 'equipos.index');
        $this->assertAllowed(2, 'GET', 'dolar.oficial');
        $this->assertAllowed(2, 'GET', 'proveedores.index');
        $this->assertAllowed(2, 'GET', 'contactos.general');
        $this->assertDenied(2, 'POST', 'proveedores.crear');
        $this->assertDenied(2, 'GET', 'facturas.index');
        $this->assertAllowed(2, 'GET', 'envios.index');
        $this->assertDenied(2, 'GET', 'envios.index', 'persona', ['vista' => 'enviados']);
        $this->assertAllowed(2, 'GET', 'envios.pendientes');
        $this->assertAllowed(2, 'POST', 'envios.confirmar');
        $this->assertDenied(2, 'GET', 'usuarios.index');
    }

    public function test_level_three_has_full_route_access(): void
    {
        $this->assertAllowed(3, 'POST', 'facturas.crear');
        $this->assertAllowed(3, 'GET', 'usuarios.index');
        $this->assertAllowed(3, 'GET', 'planillas.index');
        $this->assertAllowed(3, 'GET', 'planillas.imprimir');
        $this->assertDenied(3, 'GET', 'planillas.index', 'sucursal');
        $this->assertDenied(2, 'GET', 'planillas.index');
    }

    public function test_branch_users_can_request_items_and_confirm_remits_for_their_branch(): void
    {
        $this->assertAllowed(1, 'GET', 'equipos.index', 'sucursal');
        $this->assertAllowed(1, 'GET', 'dashboard', 'sucursal');
        $this->assertAllowed(1, 'GET', 'envios.index', 'sucursal');
        $this->assertAllowed(1, 'GET', 'envios.pendientes', 'sucursal');
        $this->assertAllowed(1, 'POST', 'envios.confirmar', 'sucursal');
        $this->assertAllowed(1, 'GET', 'envios.remito', 'sucursal');
        $this->assertAllowed(1, 'POST', 'envios.reimprimir', 'sucursal');
        $this->assertAllowed(1, 'GET', 'pedidos-sucursal.index', 'sucursal');
        $this->assertAllowed(1, 'GET', 'pedidos-sucursal.create', 'sucursal');
        $this->assertAllowed(1, 'POST', 'pedidos-sucursal.store', 'sucursal');
        $this->assertAllowed(1, 'GET', 'pedidos-sucursal.show', 'sucursal');
        $this->assertDenied(1, 'GET', 'envios.create', 'sucursal');
        $this->assertDenied(1, 'GET', 'envios.sectores', 'sucursal');
        $this->assertDenied(1, 'POST', 'envios.store', 'sucursal');
        $this->assertDenied(1, 'POST', 'pedidos-sucursal.resolver', 'sucursal');
        $this->assertDenied(1, 'POST', 'pedidos-sucursal.despachar', 'sucursal');
    }

    public function test_persona_users_at_all_levels_can_receive_the_request_inbox(): void
    {
        foreach ([1, 2, 3] as $nivel) {
            $this->assertAllowed($nivel, 'GET', 'pedidos-sucursal.index');
            $this->assertAllowed($nivel, 'GET', 'pedidos-sucursal.show');
        }
        $this->assertAllowed(1, 'POST', 'pedidos-sucursal.resolver');
        $this->assertDenied(2, 'POST', 'pedidos-sucursal.resolver');
        $this->assertAllowed(3, 'POST', 'pedidos-sucursal.resolver');
    }

    private function assertAllowed(int $nivel, string $method, string $routeName, string $tipoUsuario = 'persona'): void
    {
        $response = $this->dispatch($nivel, $method, $routeName, $tipoUsuario);
        $this->assertSame('allowed', $response->getContent());
    }

    private function assertDenied(int $nivel, string $method, string $routeName, string $tipoUsuario = 'persona', array $query = []): void
    {
        try {
            $this->dispatch($nivel, $method, $routeName, $tipoUsuario, $query);
            $this->fail("Expected {$routeName} to be denied for level {$nivel}.");
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    private function dispatch(int $nivel, string $method, string $routeName, string $tipoUsuario = 'persona', array $query = [])
    {
        $request = Request::create('/test?' . http_build_query($query), $method);
        $user = new User([
            'name' => 'Test',
            'email' => 'test@example.test',
            'nivel' => $nivel,
            'tipo_usuario' => $tipoUsuario,
        ]);
        $request->setUserResolver(fn () => $user);
        $route = new Route([$method], '/test', static fn () => null);
        $route->name($routeName);
        $request->setRouteResolver(fn () => $route);

        return app(EnsureUserLevel::class)->handle($request, fn () => response('allowed'));
    }
}
