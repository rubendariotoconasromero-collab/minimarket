<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FacturaController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function index(Request $request): Response
    {
        $sucursalFiltro = $request->user()->esAdmin()
            ? (int) $request->query('sucursal_id', 0)
            : $this->configuracion->sucursalActualId();
        $cajeroFiltro = (int) $request->query('cajero_id', 0);
        $desde = (string) $request->query('desde', '');
        $hasta = (string) $request->query('hasta', '');
        $porPagina = $this->porPagina($request);

        $query = DB::table('ventas as v')
            ->join('sucursales as s', 's.id', '=', 'v.sucursal_id')
            ->join('usuarios as u', 'u.id', '=', 'v.cajero_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
            ->select('v.*', 's.nombre as sucursal', 'u.nombre as cajero', 'c.nombre as cliente');

        if ($sucursalFiltro > 0) {
            $query->where('v.sucursal_id', $sucursalFiltro);
        }
        if ($cajeroFiltro > 0) {
            $query->where('v.cajero_id', $cajeroFiltro);
        }
        if ($desde !== '') {
            $query->whereDate('v.created_at', '>=', $desde);
        }
        if ($hasta !== '') {
            $query->whereDate('v.created_at', '<=', $hasta);
        }

        $ventas = $query->orderByDesc('v.id')->paginate($porPagina)->withQueryString();
        $ventas->through(function ($venta) {
            unset($venta->hash_solicitud, $venta->client_uuid);

            return $venta;
        });

        $ticket = null;
        $ticketItems = [];
        if ($ticketId = (int) $request->query('ticket_print', 0)) {
            $row = DB::table('ventas as v')
                ->join('sucursales as s', 's.id', '=', 'v.sucursal_id')
                ->join('usuarios as u', 'u.id', '=', 'v.cajero_id')
                ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
                ->select('v.*', 's.nombre as sucursal', 'u.nombre as cajero', 'c.nombre as cliente')
                ->where('v.id', $ticketId)
                ->when(! $request->user()->esAdmin(), fn ($q) => $q->where('v.sucursal_id', $sucursalFiltro))
                ->first();
            if ($row) {
                $ticket = (array) $row;
                unset($ticket['hash_solicitud'], $ticket['client_uuid']);
                $ticketItems = DB::table('venta_items as vi')
                    ->leftJoin('pesajes as p', 'p.venta_item_id', '=', 'vi.id')
                    ->where('vi.venta_id', $ticketId)->orderBy('vi.id')
                    ->get(['vi.*', 'p.codigo as pesaje_codigo'])->toArray();
                $ticket['total_devoluciones'] = (float) (DB::table('devoluciones')->where('venta_id', $ticketId)->sum('monto') ?? 0);
                $sid = (int) $row->sucursal_id;
                $ticket['config'] = [
                    'nombre_negocio' => $this->configuracion->get('nombre_negocio', 'Minimarket', $sid),
                    'encabezado' => $this->configuracion->get('ticket_encabezado', '', $sid),
                    'pie' => $this->configuracion->get('ticket_pie', '¡Gracias por su compra!', $sid),
                    'ancho' => $this->configuracion->get('ticket_ancho', '80', $sid),
                    'logo' => $this->configuracion->get('ticket_logo', '', $sid),
                    'mostrar_logo' => $this->configuracion->get('mostrar_logo_ticket', '1', $sid) === '1',
                ];
            }
        }

        return Inertia::render('Facturas/Index', [
            'ventas' => $ventas,
            'filtros' => [
                'sucursal_id' => $sucursalFiltro,
                'cajero_id' => $cajeroFiltro,
                'desde' => $desde,
                'hasta' => $hasta,
                'limit' => $porPagina,
            ],
            'sucursales' => Sucursal::orderBy('nombre')->get(['id', 'nombre']),
            'cajeros' => User::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'esAdmin' => $request->user()->esAdmin(),
            'ticket' => $ticket,
            'ticketItems' => $ticketItems,
        ]);
    }

    private function porPagina(Request $request): int
    {
        $l = (int) $request->query('limit', 10);

        return in_array($l, [10, 25, 50, 100], true) ? $l : 10;
    }
}
