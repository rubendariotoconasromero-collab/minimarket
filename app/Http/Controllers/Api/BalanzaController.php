<?php

namespace App\Http\Controllers\Api;

use App\Domain\Configuracion\ConfiguracionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class BalanzaController
{
    public function __invoke(ConfiguracionService $config): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        if ((string) $config->get('bascula_habilitada', '0') !== '1') {
            return response()->json(['error' => 'Balanza desactivada'], 403, $headers);
        }

        // Solo el servidor define el destino. La caja no puede indicar una URL de la LAN.
        $ip = config('services.balanza.ip');
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return response()->json(['error' => 'IP de balanza inválida'], 503, $headers);
        }

        try {
            $respuesta = Http::acceptJson()->withoutRedirecting()
                ->connectTimeout(0.5)->timeout(0.8)
                ->get("http://{$ip}:5000/api/peso");
        } catch (ConnectionException) {
            return response()->json(['error' => 'Sin conexión con la balanza'], 503, $headers);
        }

        $datos = $respuesta->json();
        if (! $respuesta->ok() || ($datos['unidad'] ?? null) !== 'kg'
            || ! is_int($datos['lecturas'] ?? null) || ! is_bool($datos['conectada'] ?? null)
            || ! is_bool($datos['estable'] ?? null)
            || ($datos['conectada'] && ! is_int($datos['gramos'] ?? null))) {
            return response()->json(['error' => 'Respuesta de balanza inválida'], 502, $headers);
        }

        $gramos = $datos['conectada'] ? $datos['gramos'] : null;

        return response()->json([
            'conectada' => $datos['conectada'],
            'estable' => $datos['conectada'] && $datos['estable'],
            'lecturas' => $datos['lecturas'],
            'gramos' => $gramos,
            'peso' => $gramos === null ? null : $gramos / 1000,
            'unidad' => 'kg',
        ], 200, $headers);
    }
}
