<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function index(Request $request): Response
    {
        [$desde, $hasta, $sucFiltro, $cajeroFiltro, $wf, $pf] = $this->filtros($request);
        $tab = (string) $request->query('tab', 'resumen');
        $diasPeriodo = max(1, (int) ((strtotime($hasta) - strtotime($desde)) / 86400) + 1);

        $kpi = DB::table('ventas as v')->whereRaw($wf, $pf)
            ->where('v.estado', 'completada')
            ->selectRaw('COALESCE(SUM(v.total),0) as t, COUNT(*) as n')
            ->first();

        $costoVendido = (float) (DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
            ->join('productos as p', 'p.id', '=', 'vi.producto_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->sum(DB::raw('vi.cantidad * vi.costo_unitario')) ?? 0);

        $gastosQuery = DB::table('gastos')->whereBetween('created_at', [$desde . ' 00:00:00', $hasta . ' 23:59:59']);
        if ($sucFiltro > 0) {
            $gastosQuery->where('sucursal_id', $sucFiltro);
        }
        $totalGastos = (float) ($gastosQuery->sum('monto') ?? 0);

        $totalVentas = (float) ($kpi->t ?? 0);
        $nVentas = (int) ($kpi->n ?? 0);

        $devQuery = DB::table('devoluciones as dv')
            ->join('ventas as v', 'v.id', '=', 'dv.venta_id')
            ->whereBetween('dv.created_at', [$desde . ' 00:00:00', $hasta . ' 23:59:59']);
        if ($sucFiltro > 0) {
            $devQuery->where('v.sucursal_id', $sucFiltro);
        }
        $totalDevoluciones = (float) ($devQuery->sum('dv.monto') ?? 0);

        $ganancia = $totalVentas - $totalDevoluciones - $costoVendido - $totalGastos;

        $invQuery = DB::table('producto_sucursal as ps')
            ->join('productos as p', 'p.id', '=', 'ps.producto_id')
            ->where('p.activo', true);
        if ($sucFiltro > 0) {
            $invQuery->where('ps.sucursal_id', $sucFiltro);
        }
        $inv = (clone $invQuery)
            ->selectRaw('COALESCE(SUM(ps.stock*p.precio_costo),0) as costo, COALESCE(SUM(ps.stock*p.precio_venta),0) as venta')
            ->first();
        $valorCosto = (float) ($inv->costo ?? 0);
        $valorVenta = (float) ($inv->venta ?? 0);

        $porMetodoRows = DB::table('ventas as v')->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->select('v.metodo_pago as nombre', DB::raw('COALESCE(SUM(v.pago_efectivo),0) as ef, COALESCE(SUM(v.pago_qr),0) as qr, COALESCE(SUM(v.pago_tarjeta),0) as tj, COALESCE(SUM(v.pago_credito),0) as cr, COALESCE(SUM(v.total),0) as t'))
            ->groupBy('v.metodo_pago')->get();
        $sumMetodo = ['efectivo' => 0.0, 'qr' => 0.0, 'tarjeta' => 0.0, 'credito' => 0.0];
        foreach ($porMetodoRows as $m) {
            $sumMetodo['efectivo'] += (float) $m->ef;
            $sumMetodo['qr'] += (float) $m->qr;
            $sumMetodo['tarjeta'] += (float) $m->tj;
            $sumMetodo['credito'] += (float) $m->cr;
            if ((float) $m->ef + (float) $m->qr + (float) $m->tj + (float) $m->cr <= 0) {
                $k = $m->nombre === 'mixto' ? 'efectivo' : $m->nombre;
                if (isset($sumMetodo[$k])) {
                    $sumMetodo[$k] += (float) $m->t;
                }
            }
        }

        $porDepto = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
            ->join('productos as p', 'p.id', '=', 'vi.producto_id')
            ->leftJoin('departamentos as d', 'd.id', '=', 'p.departamento_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->selectRaw("COALESCE(d.nombre,'Sin departamento') as nombre, COALESCE(SUM(vi.importe),0) as t")
            ->groupBy('nombre')->orderByDesc('t')->get();

        $gananciaDepto = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
            ->join('productos as p', 'p.id', '=', 'vi.producto_id')
            ->leftJoin('departamentos as d', 'd.id', '=', 'p.departamento_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->selectRaw("COALESCE(d.nombre,'Sin departamento') as nombre, COALESCE(SUM(vi.importe - vi.cantidad*vi.costo_unitario),0) as t")
            ->groupBy('nombre')->orderByDesc('t')->get();

        $gastosQ = DB::table('gastos as g')
            ->leftJoin('gastos_categorias as gc', 'gc.id', '=', 'g.categoria_id')
            ->whereBetween('g.created_at', [$desde . ' 00:00:00', $hasta . ' 23:59:59']);
        if ($sucFiltro > 0) {
            $gastosQ->where('g.sucursal_id', $sucFiltro);
        }
        $gastosCat = $gastosQ->selectRaw("COALESCE(gc.nombre,'General') as nombre, COALESCE(SUM(g.monto),0) as t")
            ->groupBy('nombre')->orderByDesc('t')->get();

        $porHoraRaw = DB::table('ventas as v')->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->selectRaw('HOUR(v.created_at) as h, COALESCE(SUM(v.total),0) as t')
            ->groupBy('h')->get();
        $porHora = array_fill(0, 24, 0.0);
        foreach ($porHoraRaw as $r) {
            $porHora[(int) $r->h] = (float) $r->t;
        }

        $porUsuario = DB::table('ventas as v')
            ->join('usuarios as u', 'u.id', '=', 'v.cajero_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->selectRaw('u.nombre as nombre, COALESCE(SUM(v.total),0) as t, COUNT(*) as n')
            ->groupBy('u.id', 'u.nombre')->orderByDesc('t')->get();

        $masVendidos = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
            ->join('productos as p', 'p.id', '=', 'vi.producto_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->select('p.descripcion', DB::raw('SUM(vi.cantidad) as cant, SUM(vi.importe) as t'))
            ->groupBy('p.id', 'p.descripcion')->orderByDesc('cant')->limit(10)->get();

        $rotacion = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
            ->join('productos as p', 'p.id', '=', 'vi.producto_id')
            ->leftJoin('departamentos as d', 'd.id', '=', 'p.departamento_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->selectRaw("COALESCE(d.nombre,'Sin departamento') as nombre, COALESCE(SUM(vi.cantidad*vi.costo_unitario),0) as costo_vendido")
            ->groupBy('nombre')->get();
        foreach ($rotacion as $r) {
            $stockQuery = DB::table('producto_sucursal as ps')
                ->join('productos as p2', 'p2.id', '=', 'ps.producto_id')
                ->leftJoin('departamentos as d2', 'd2.id', '=', 'p2.departamento_id')
                ->where('d2.nombre', $r->nombre);
            if ($sucFiltro > 0) {
                $stockQuery->where('ps.sucursal_id', $sucFiltro);
            }
            $r->valor_stock = (float) ($stockQuery->sum(DB::raw('ps.stock * p2.precio_costo')) ?? 0);
            $r->rotacion = $r->valor_stock > 0 ? round((float) $r->costo_vendido / $r->valor_stock, 2) : 0;
        }

        $ventasDetalle = [];
        $vendidosDetalle = [];
        $qrDetalle = [];
        $qrStats = [];

        if ($tab === 'ventas') {
            $ventasDetalle = DB::table('ventas as v')
                ->join('sucursales as s', 's.id', '=', 'v.sucursal_id')
                ->join('usuarios as u', 'u.id', '=', 'v.cajero_id')
                ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
                ->select('v.*', 's.nombre as sucursal', 'u.nombre as cajero', 'c.nombre as cliente')
                ->whereRaw($wf, $pf)
                ->orderByDesc('v.id')->limit(200)->get();
        }
        if ($tab === 'vendidos') {
            $vendidosDetalle = DB::table('venta_items as vi')
                ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
                ->join('productos as p', 'p.id', '=', 'vi.producto_id')
                ->whereRaw($wf, $pf)->where('v.estado', 'completada')
                ->select('p.codigo_barras', 'p.descripcion',
                    DB::raw('SUM(vi.cantidad) as cant, SUM(vi.cantidad*vi.costo_unitario) as costo, SUM(vi.importe) as importe'))
                ->groupBy('p.id')->orderByDesc('cant')->limit(200)->get();
        }
        if ($tab === 'qr') {
            $queryQr = DB::table('qr_pagos as q')
                ->join('sucursales as s', 's.id', '=', 'q.sucursal_id')
                ->select('q.*', 's.nombre as sucursal')
                ->whereBetween('q.created_at', [$desde . ' 00:00:00', $hasta . ' 23:59:59']);
            if ($sucFiltro > 0) {
                $queryQr->where('q.sucursal_id', $sucFiltro);
            }
            $qrDetalle = $queryQr->orderByDesc('q.id')->limit(200)->get();
            $qrStats = DB::table('qr_pagos')
                ->whereBetween('created_at', [$desde . ' 00:00:00', $hasta . ' 23:59:59'])
                ->selectRaw('estado, COUNT(*) as n, COALESCE(SUM(monto),0) as t')
                ->groupBy('estado')->get();
        }

        $chart = [
            'metodoLabels' => ['Efectivo', 'QR', 'Tarjeta', 'Crédito'],
            'metodoData' => array_map(fn ($k) => round($sumMetodo[$k], 2), ['efectivo', 'qr', 'tarjeta', 'credito']),
            'deptoLabels' => $porDepto->pluck('nombre')->all(),
            'deptoData' => $porDepto->map(fn ($r) => (float) $r->t)->all(),
            'horaData' => array_map(fn ($v) => round($v, 2), $porHora),
            'gastosLabels' => $gastosCat->pluck('nombre')->all(),
            'gastosData' => $gastosCat->map(fn ($r) => (float) $r->t)->all(),
            'comparativa' => [round($totalVentas, 2), round($costoVendido, 2), round($totalGastos, 2), round($ganancia, 2), round($totalDevoluciones, 2)],
        ];

        return Inertia::render('Reportes/Index', [
            'tab' => $tab,
            'periodo' => (string) $request->query('periodo', 'hoy'),
            'desde' => $desde, 'hasta' => $hasta,
            'sucursalFiltro' => $sucFiltro, 'cajeroFiltro' => $cajeroFiltro,
            'kpis' => [
                'total_ventas' => round($totalVentas, 2),
                'n_ventas' => $nVentas,
                'costo_vendido' => round($costoVendido, 2),
                'total_gastos' => round($totalGastos, 2),
                'total_devoluciones' => round($totalDevoluciones, 2),
                'ganancia_neta' => round($ganancia, 2),
                'valor_inventario_costo' => round($valorCosto, 2),
                'valor_inventario_venta' => round($valorVenta, 2),
                'margen_potencial' => round($valorVenta - $valorCosto, 2),
                'ticket_promedio' => $nVentas > 0 ? round($totalVentas / $nVentas, 2) : 0,
                'proyeccion_mensual' => round(($totalVentas / $diasPeriodo) * 30, 2),
                'promedio_diario' => round($totalVentas / $diasPeriodo, 2),
                'dias_periodo' => $diasPeriodo,
            ],
            'sumMetodo' => array_map(fn ($v) => round($v, 2), $sumMetodo),
            'porDepto' => $porDepto,
            'gananciaDepto' => $gananciaDepto,
            'gastosCat' => $gastosCat,
            'porUsuario' => $porUsuario,
            'masVendidos' => $masVendidos,
            'rotacion' => $rotacion,
            'ventasDetalle' => $ventasDetalle,
            'vendidosDetalle' => $vendidosDetalle,
            'qrDetalle' => $qrDetalle,
            'qrStats' => $qrStats,
            'chart' => $chart,
            'sucursales' => Sucursal::orderBy('nombre')->get(['id', 'nombre']),
            'cajeros' => User::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'esAdmin' => $request->user()->esAdmin(),
        ]);
    }

    public function exportarVentas(Request $request): StreamedResponse
    {
        [$desde, $hasta, $sucFiltro, $cajeroFiltro, $wf, $pf] = $this->filtros($request);
        $rows = DB::table('ventas as v')
            ->join('sucursales as s', 's.id', '=', 'v.sucursal_id')
            ->join('usuarios as u', 'u.id', '=', 'v.cajero_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
            ->select('v.id', 'v.folio', 'v.created_at', 's.nombre as sucursal', 'u.nombre as cajero', 'c.nombre as cliente', 'v.metodo_pago', 'v.total', 'v.estado')
            ->whereRaw($wf, $pf)
            ->orderBy('v.id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Folio', 'Fecha', 'Sucursal', 'Cajero', 'Cliente', 'Metodo', 'Total', 'Estado']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->id, $r->folio, $r->created_at, $r->sucursal, $r->cajero, $r->cliente, $r->metodo_pago, $r->total, $r->estado]);
            }
            fclose($out);
        }, 'ventas.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportarVendidos(Request $request): StreamedResponse
    {
        [$desde, $hasta, $sucFiltro, $cajeroFiltro, $wf, $pf] = $this->filtros($request);
        $rows = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.venta_id')
            ->join('productos as p', 'p.id', '=', 'vi.producto_id')
            ->whereRaw($wf, $pf)->where('v.estado', 'completada')
            ->select('p.codigo_barras', 'p.descripcion', DB::raw('SUM(vi.cantidad) as cant, SUM(vi.importe) as t'))
            ->groupBy('p.id')->orderByDesc('cant')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Codigo', 'Descripcion', 'Cantidad', 'Total Bs']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->codigo_barras, $r->descripcion, $r->cant, $r->t]);
            }
            fclose($out);
        }, 'productos_vendidos.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: int, 4: string, 5: array}
     *         [desde, hasta, sucursalFiltro, cajeroFiltro, whereVentas, params]
     */
    private function filtros(Request $request): array
    {
        $periodo = (string) $request->query('periodo', 'hoy');
        $desde = (string) $request->query('desde', '');
        $hasta = (string) $request->query('hasta', '');

        switch ($periodo) {
            case 'semana':
                $desde = $desde ?: now()->subDays(6)->toDateString(); $hasta = $hasta ?: today()->toDateString(); break;
            case 'mes':
                $desde = $desde ?: now()->startOfMonth()->toDateString(); $hasta = $hasta ?: today()->toDateString(); break;
            case 'custom':
                $desde = $desde ?: today()->toDateString(); $hasta = $hasta ?: today()->toDateString(); break;
            default:
                $desde = today()->toDateString(); $hasta = today()->toDateString();
        }

        $sucFiltro = $request->user()->esAdmin()
            ? (int) $request->query('sucursal_id', 0)
            : $this->configuracion->sucursalActualId();
        $cajeroFiltro = (int) $request->query('cajero_id', 0);

        $wf = 'v.estado = "completada" AND DATE(v.created_at) BETWEEN ? AND ?';
        $pf = [$desde, $hasta];
        if ($sucFiltro > 0) {
            $wf .= ' AND v.sucursal_id = ?';
            $pf[] = $sucFiltro;
        }
        if ($cajeroFiltro > 0) {
            $wf .= ' AND v.cajero_id = ?';
            $pf[] = $cajeroFiltro;
        }

        return [$desde, $hasta, $sucFiltro, $cajeroFiltro, $wf, $pf];
    }
}
