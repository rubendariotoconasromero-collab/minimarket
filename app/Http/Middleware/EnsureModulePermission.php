<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModulePermission
{
    public function handle(Request $request, Closure $next, string $permiso): Response
    {
        $usuario = $request->user();

        // Permisos alternativos separados por | (ej. permiso:productos|compras)
        $permitido = $usuario && collect(explode('|', $permiso))
            ->contains(fn (string $p) => $usuario->tienePermiso(trim($p)));

        if (! $permitido) {
            abort(403, 'No tienes permiso para acceder a este módulo.');
        }

        return $next($request);
    }
}
