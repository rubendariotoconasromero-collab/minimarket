<?php

namespace App\Http\Middleware;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Sucursal;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $usuario = $request->user();
        $configuracion = app(ConfiguracionService::class);

        $permisos = [];
        $sucursal = null;
        if ($usuario) {
            $permisos = $usuario->esAdmin()
                ? Permissions::claves()
                : array_values((array) ($usuario->permisos ?? []));

            $actualId = $configuracion->sucursalActualId();
            $sucursal = [
                'id' => $actualId,
                'nombre' => Sucursal::find($actualId)?->nombre,
                'lista' => Sucursal::query()->where('activa', true)->orderBy('nombre')->get(['id', 'nombre']),
                'puedeCambiar' => $usuario->esAdmin() || empty($usuario->sucursal_id),
            ];
        }

        return array_merge(parent::share($request), [
            'app' => [
                'esLocal' => app()->isLocal(),
            ],
            'auth' => [
                'user' => $usuario ? [
                    'id' => $usuario->id,
                    'nombre' => $usuario->nombre,
                    'usuario' => $usuario->usuario,
                    'rol' => $usuario->rol,
                    'sucursal_id' => $usuario->sucursal_id,
                ] : null,
                'permisos' => $permisos,
            ],
            'sucursal' => $sucursal,
            'negocio' => $this->negocio($configuracion),
            'alertas' => $usuario ? $this->alertasInventario($configuracion->sucursalActualId()) : ['stock_bajo' => 0, 'por_vencer' => 0, 'total' => 0],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }

    /** Nombre y logo configurados; en el login se usa la primera sucursal activa. */
    private function negocio(ConfiguracionService $configuracion): array
    {
        try {
            $sucursalId = $configuracion->sucursalActualId();
            $nombre = trim((string) $configuracion->get('nombre_negocio', 'Minimarket POS', $sucursalId));
            $logo = trim((string) $configuracion->get('ticket_logo', '', $sucursalId));

            return [
                'nombre' => $nombre !== '' ? $nombre : 'Minimarket POS',
                'logo' => $logo,
            ];
        } catch (\Throwable) {
            return ['nombre' => 'Minimarket POS', 'logo' => ''];
        }
    }

    /** Conteos para la campana de alertas del topbar (0 si la BD aún no está lista). */
    private function alertasInventario(int $sucursalId): array
    {
        try {
            $bajos = \Illuminate\Support\Facades\DB::table('producto_sucursal as ps')
                ->join('productos as p', 'p.id', '=', 'ps.producto_id')
                ->where('ps.sucursal_id', $sucursalId)
                ->where('p.activo', true)
                ->where('p.usa_inventario', true)
                ->where('p.tipo_venta', '<>', 'paquete')
                ->whereColumn('ps.stock', '<=', 'ps.minimo')
                ->where('ps.minimo', '>', 0)
                ->count();

            $meses = max(1, (int) (app(\App\Domain\Configuracion\ConfiguracionService::class)->get('alerta_vencimiento_meses', '1', $sucursalId) ?: 1));
            $porVencer = \Illuminate\Support\Facades\DB::table('stock_lotes as l')
                ->where('l.sucursal_id', $sucursalId)
                ->where('l.cantidad', '>', 0)
                ->whereDate('l.fecha_vencimiento', '<=', now()->addMonths($meses)->toDateString())
                ->distinct()
                ->count('l.producto_id');

            return [
                'stock_bajo' => $bajos,
                'por_vencer' => $porVencer,
                'total' => $bajos + $porVencer,
            ];
        } catch (\Throwable) {
            return ['stock_bajo' => 0, 'por_vencer' => 0, 'total' => 0];
        }
    }
}
