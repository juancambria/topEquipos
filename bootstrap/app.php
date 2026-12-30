<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Database\QueryException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // El QR debe validarse como texto exacto, sin recortar espacios.
        $middleware->trimStrings(except: [fn ($request) => $request->is('equipos/vinculacion-qr/*')]);
        $middleware->alias([
            'auth' => \Illuminate\Auth\Middleware\Authenticate::class,
            'nivel' => \App\Http\Middleware\EnsureUserLevel::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\PreserveWindowQueryOnRedirect::class,
            \App\Http\Middleware\UseMobileQrInterface::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (QueryException $e, $request) {
            $errorInfo = $e->errorInfo ?? [];
            $sqlState = (string) ($errorInfo[0] ?? '');
            $driverCode = (int) ($errorInfo[1] ?? 0);
            $message = (string) ($errorInfo[2] ?? $e->getMessage());

            $esDuplicado = $sqlState === '23000'
                && ($driverCode === 1062 || stripos($message, 'duplicate entry') !== false);

            if (! $esDuplicado) {
                return null;
            }

            $msg = 'Ya existe un registro con esos datos. Revisá los campos clave e intentá nuevamente.';

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                ], 422);
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', $msg);
        });
    })->create();
