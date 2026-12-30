<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class DolarController extends Controller
{
    private const CACHE_KEY = 'dolar.oficial.v1';
    private const CACHE_TTL_SECONDS = 120;
    private const API_URL = 'https://dolarapi.com/v1/dolares/oficial';

    public function oficial(): JsonResponse
    {
        $cached = Cache::get(self::CACHE_KEY);

        try {
            $response = Http::timeout(8)->acceptJson()->get(self::API_URL);

            if ($response->ok()) {
                $payload = $response->json();
                if (is_array($payload) && isset($payload['compra'], $payload['venta'], $payload['fechaActualizacion'])) {
                    $data = [
                        'moneda' => (string) ($payload['moneda'] ?? 'USD'),
                        'casa' => (string) ($payload['casa'] ?? 'oficial'),
                        'nombre' => (string) ($payload['nombre'] ?? 'Oficial'),
                        'compra' => (float) $payload['compra'],
                        'venta' => (float) $payload['venta'],
                        'fechaActualizacion' => (string) $payload['fechaActualizacion'],
                        'fetchedAt' => now()->toIso8601String(),
                    ];

                    Cache::put(self::CACHE_KEY, $data, now()->addSeconds(self::CACHE_TTL_SECONDS));

                    return response()->json([
                        'success' => true,
                        'from_cache' => false,
                        'data' => $data,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // Si falla el upstream usamos caché previa.
        }

        if (is_array($cached) && isset($cached['compra'], $cached['venta'])) {
            return response()->json([
                'success' => true,
                'from_cache' => true,
                'data' => $cached,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'No se pudo obtener la cotización del dólar oficial.',
        ], 503);
    }
}
