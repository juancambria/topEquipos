<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseMobileQrInterface
{
    public function handle(Request $request, Closure $next): Response
    {
        // Solo teléfonos: una PC con ventana pequeña conserva su interfaz.
        // Es selección de interfaz, no una autorización ni un rol de usuario.
        if ($request->user() && $request->user()->nivel !== 3) {
            return $next($request);
        }

        $phone = $request->header('Sec-CH-UA-Mobile') === '?1'
            || preg_match('/iPhone|iPod|Android.*Mobile|Windows Phone|IEMobile|Opera Mini/i', $request->userAgent() ?? '');

        if (! $phone || $request->expectsJson()) {
            return $next($request);
        }

        if ($request->isMethod('GET')) {
            if ($request->is('login') && ! $request->user()) {
                $request->attributes->set('mobile_qr', true);
                return $next($request);
            }

            if ($request->user() && $request->is('equipos/vinculacion-qr')) {
                return redirect()->route('mobile.vinculacionQr', $request->query());
            }

            if ($request->user() && ! $request->is('movil', 'movil/*', 'equipo/*', 'up')) {
                return redirect()->route('mobile.qr');
            }
        }

        $response = $next($request);

        if ($request->isMethod('POST') && $request->is('login') && $request->user()?->nivel === 3 && $response->isRedirect()) {
            return redirect()->route('mobile.qr');
        }

        return $response;
    }
}
