<?php

namespace App\Http\Middleware;

use App\Domain\Configuracion\ConfiguracionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveBranch
{
    public function __construct(private readonly ConfiguracionService $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $sucursal = $this->config->sucursalActual();
        abort_unless($usuario->activo && $sucursal?->activa, 403, 'Usuario o sucursal inactivos.');
        abort_if(! $usuario->esAdmin() && $usuario->sucursal_id && $usuario->sucursal_id !== $sucursal->id,
            403, 'La sucursal no corresponde al usuario.');
        abort_if($request->has('sucursal_id') && $request->integer('sucursal_id') !== $sucursal->id,
            409, 'La sucursal activa cambió. Actualiza la pantalla.');

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
