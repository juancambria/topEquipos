<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserLevel
{
    private const LEVEL_TWO_PREFIXES = [
        'marcas.',
        'tipos.',
        'atributosTiposEquipos.',
        'proveedores.',
        'contactos.',
        'ubicaciones.',
        'sectores.',
        'puestos.',
        'lugares.equiposSector.',
        'modelos.',
        'equipos.',
        'historial.',
        'herramientas.',
        'materiales.',
        'personasTecnicos.',
        'incidencias.',
        'partesTrabajo.',
    ];

    public function handle(Request $request, Closure $next, string ...$levels): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if ($user->esSucursal()) {
            $routeName = (string) $request->route()?->getName();
            $canReadShipment = in_array($routeName, [
                'dashboard',
                'equipos.index',
                'envios.index',
                'envios.pendientes',
                'envios.remito',
                'pedidos-sucursal.index',
                'pedidos-sucursal.create',
                'pedidos-sucursal.show',
            ], true) && in_array($request->method(), ['GET', 'HEAD'], true);

            $canWriteShipment = in_array($routeName, [
                'envios.confirmar',
                'envios.reimprimir',
                'pedidos-sucursal.store',
            ], true) && $request->method() === 'POST';
            if ($user->nivel === 1 && ($canReadShipment || $canWriteShipment)) {
                return $next($request);
            }

            abort(403);
        }

        if ($user->nivel === 3) {
            return $next($request);
        }

        if ($levels !== [] && in_array((string) $user->nivel, $levels, true)) {
            return $next($request);
        }

        $routeName = (string) $request->route()?->getName();
        $method = $request->method();

        if ($user->nivel === 1) {
            $shipmentRoute = in_array($routeName, [
                'dashboard',
                'equipos.index',
                'envios.index',
                'envios.pendientes',
                'envios.confirmar',
                'envios.sectores',
                'envios.puestos',
                'envios.store',
                'envios.remito',
                'envios.reimprimir',
                'pedidos-sucursal.index',
                'pedidos-sucursal.show',
                'pedidos-sucursal.resolver',
                'pedidos-sucursal.despachar',
            ], true);

            if ($shipmentRoute) {
                return $next($request);
            }

            abort(403);
        }

        if ($user->nivel === 2) {
            $allowed = in_array($routeName, ['dashboard', 'dolar.oficial'], true)
                || $routeName === 'envios.pendientes'
                || ($routeName === 'envios.index' && $request->query('vista', 'recibidos') === 'recibidos')
                || in_array($routeName, ['pedidos-sucursal.index', 'pedidos-sucursal.show'], true)
                || collect(self::LEVEL_TWO_PREFIXES)->contains(
                    fn (string $prefix) => str_starts_with($routeName, $prefix)
                );

            if ($allowed && in_array($method, ['GET', 'HEAD'], true)) {
                return $next($request);
            }

            if (
                ($user->tipo_usuario ?? 'persona') === 'persona'
                && $routeName === 'envios.confirmar'
                && $method === 'POST'
            ) {
                return $next($request);
            }
        }

        abort(403);
    }
}
