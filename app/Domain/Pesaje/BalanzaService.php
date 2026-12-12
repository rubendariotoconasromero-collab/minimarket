<?php

namespace App\Domain\Pesaje;

use App\Domain\Configuracion\ConfiguracionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;

class BalanzaService
{
    public function __construct(private readonly ConfiguracionService $config) {}

    public function leer(): array
    {
        if ((string) $this->config->get('bascula_habilitada', '0') !== '1') {
            $this->error('Balanza desactivada', 403);
        }

        // Solo el servidor define el destino. La caja no puede indicar una URL de la LAN.
        $ip = config('services.balanza.ip');
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $this->error('IP de balanza inválida', 503);
        }

        try {
            $respuesta = Http::acceptJson()->withoutRedirecting()
                ->connectTimeout(0.5)->timeout(0.8)
                ->get("http://{$ip}:5000/api/peso");
        } catch (ConnectionException) {
            $this->error('Sin conexión con la balanza', 503);
        }

        $datos = $respuesta->json();
        if (! $respuesta->ok() || ($datos['unidad'] ?? null) !== 'kg'
            || ! is_int($datos['lecturas'] ?? null) || ! is_bool($datos['conectada'] ?? null)
            || ! is_bool($datos['estable'] ?? null)
            || ($datos['conectada'] && ! is_int($datos['gramos'] ?? null))) {
            $this->error('Respuesta de balanza inválida', 502);
        }

        $gramos = $datos['conectada'] ? $datos['gramos'] : null;

        return [
            'conectada' => $datos['conectada'],
            'estable' => $datos['conectada'] && $datos['estable'],
            'lecturas' => $datos['lecturas'],
            'gramos' => $gramos,
            'peso' => $gramos === null ? null : $gramos / 1000,
            'unidad' => 'kg',
        ];
    }

    private function error(string $mensaje, int $estado): never
    {
        throw new HttpResponseException(response()->json(
            ['error' => $mensaje], $estado, ['Cache-Control' => 'private, no-store']
        ));
    }
}
