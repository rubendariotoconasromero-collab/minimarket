<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Exceptions\StockInsuficienteException;
use App\Models\Ajuste;
use App\Models\AjusteItem;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\ProductoComponente;
use App\Models\Proveedor;
use App\Models\StockLote;
use App\Support\FolioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventarioController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
        private readonly FolioService $folios,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $vista = $request->query('view', 'principal');
        $filtro = (string) $request->query('filter', '');
        $porPagina = $this->porPagina($request);

        $base = DB::table('producto_sucursal as ps')
            ->join('productos as p', 'p.id', '=', 'ps.producto_id')
            ->where('ps.sucursal_id', $sucursalId)
            ->where('p.activo', true);

        $agg = (clone $base)
            ->selectRaw('COALESCE(SUM(ps.stock * p.precio_costo), 0) as valor_costo, COUNT(*) as n')
            ->first();

        $query = $this->filtrarExistencias(clone $base, $request, $filtro, $sucursalId);
        $filas = $query
            ->select('p.*', 'ps.id as ps_id', 'ps.stock', 'ps.minimo', 'ps.maximo')
            ->selectSub(
                StockLote::query()->selectRaw('MIN(fecha_vencimiento)')
                    ->whereColumn('stock_lotes.producto_id', 'p.id')
                    ->where('stock_lotes.sucursal_id', $sucursalId)
                    ->where('stock_lotes.cantidad', '>', 0),
                'proximo_vencimiento'
            )
            ->orderBy('p.descripcion')
            ->paginate($porPagina)
            ->withQueryString();

        $idsPagina = $filas->getCollection()->pluck('id')->all();
        $paquetesCalculados = ProductoComponente::query()
            ->whereIn('paquete_id', $idsPagina)
            ->distinct()
            ->pluck('paquete_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $filas->getCollection()->transform(function ($p) use ($paquetesCalculados, $sucursalId) {
            $p->stock_calculado = in_array((int) $p->id, $paquetesCalculados, true);
            if ($p->stock_calculado) {
                $p->stock = $this->stock->disponibleParaVenta(Producto::findOrFail($p->id), $sucursalId);
            }

            return $p;
        });

        $lotesPorProducto = StockLote::query()
            ->where('sucursal_id', $sucursalId)
            ->whereIn('producto_id', $idsPagina)
            ->where('cantidad', '>', 0)
            ->orderBy('fecha_vencimiento')
            ->get(['id', 'producto_id', 'fecha_vencimiento', 'cantidad'])
            ->groupBy('producto_id');

        $bajos = (clone $base)
            ->where('p.usa_inventario', true)
            ->where('p.tipo_venta', '<>', 'paquete')
            ->whereColumn('ps.stock', '<=', 'ps.minimo')
            ->where('ps.minimo', '>', 0)
            ->count();

        return Inertia::render('Inventario/Index', [
            'existencias' => $filas,
            'lotesPorProducto' => $lotesPorProducto,
            'valorTotalCosto' => (float) ($agg->valor_costo ?? 0),
            'totalProductos' => (int) ($agg->n ?? 0),
            'stockBajo' => $bajos,
            'view' => $vista,
            'filtros' => [
                'q' => trim((string) $request->query('q', '')),
                'departamento_id' => (int) $request->query('departamento_id', 0),
                'proveedor_id' => (int) $request->query('proveedor_id', 0),
                'filter' => $filtro,
                'limit' => $porPagina,
            ],
            'departamentos' => Departamento::orderBy('nombre')->get(['id', 'nombre']),
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'productosSelect' => Producto::where('activo', true)->orderBy('descripcion')
                ->limit(500)->get(['id', 'descripcion', 'usa_vencimiento']),
        ]);
    }

    public function historial(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();

        $query = DB::table('movimientos_kardex as k')
            ->join('productos as p', 'p.id', '=', 'k.producto_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'k.usuario_id')
            ->select('k.*', 'p.descripcion as producto', 'p.codigo_barras', 'u.nombre as usuario')
            ->where('k.sucursal_id', $sucursalId);

        if ($pid = (int) $request->query('producto_id', 0)) {
            $query->where('k.producto_id', $pid);
        }
        if ($desde = $request->query('hist_desde')) {
            $query->whereDate('k.created_at', '>=', $desde);
        }
        if ($hasta = $request->query('hist_hasta')) {
            $query->whereDate('k.created_at', '<=', $hasta);
        }

        return Inertia::render('Inventario/Historial', [
            'historial' => $query->orderByDesc('k.id')->paginate(25)->withQueryString(),
            'filtros' => [
                'producto_id' => (int) $request->query('producto_id', 0),
                'hist_desde' => (string) $request->query('hist_desde', ''),
                'hist_hasta' => (string) $request->query('hist_hasta', ''),
            ],
            'productosSelect' => Producto::where('activo', true)->orderBy('descripcion')
                ->limit(500)->get(['id', 'descripcion']),
        ]);
    }

    public function movimiento(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'producto_id' => ['required', 'exists:productos,id'],
            'tipo' => ['required', 'in:entrada,salida'],
            'cantidad' => ['required', 'numeric', 'gt:0'],
            'fecha_vencimiento' => ['nullable', 'date'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $producto = Producto::findOrFail($datos['producto_id']);
        if ($datos['tipo'] === 'entrada' && $producto->usa_vencimiento && empty($datos['fecha_vencimiento'] ?? null)) {
            throw ValidationException::withMessages([
                'fecha_vencimiento' => 'La fecha de vencimiento del lote es obligatoria en entradas de productos con vencimiento.',
            ]);
        }

        $sucursalId = $this->configuracion->sucursalActualId();
        $delta = $datos['tipo'] === 'entrada' ? (float) $datos['cantidad'] : -(float) $datos['cantidad'];

        try {
            $this->stock->mover(
                $producto->id,
                $sucursalId,
                $delta,
                $datos['tipo'],
                $datos['motivo'] ?? 'Ajuste manual de inventario',
                'MANUAL',
                $request->user()->id,
                $datos['fecha_vencimiento'] ?? null,
            );
        } catch (StockInsuficienteException $e) {
            throw ValidationException::withMessages(['cantidad' => $e->getMessage()]);
        }

        return back()->with('success', 'Movimiento de inventario registrado.');
    }

    public function ajusteMasivo(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'cantidades' => ['required', 'array'],
            'cantidades.*' => ['required', 'numeric', 'min:0'],
            'fecha_vencimiento' => ['nullable', 'date'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $n = 0;

        DB::transaction(function () use ($datos, $sucursalId, $request, &$n) {
            $folio = $this->folios->siguiente('AJ', 'ajustes', $sucursalId);
            $ajuste = Ajuste::create([
                'folio' => $folio,
                'sucursal_id' => $sucursalId,
                'usuario_id' => $request->user()->id,
                'tipo' => 'ajuste_masivo',
                'motivo' => 'Ajuste masivo desde inventario',
            ]);

            foreach ($datos['cantidades'] as $productoId => $nuevo) {
                $producto = Producto::find((int) $productoId);
                if (! $producto) {
                    continue;
                }
                $antes = $this->stock->stockActual($producto->id, $sucursalId);
                $diff = (float) $nuevo - $antes;
                if (abs($diff) < 0.0001) {
                    continue;
                }

                $fechaEntrada = $this->stock->proximoVencimiento($producto->id, $sucursalId) ?? ($datos['fecha_vencimiento'] ?? null);
                $this->stock->mover(
                    $producto->id, $sucursalId, $diff, 'ajuste', 'Ajuste masivo', $folio,
                    $request->user()->id, $diff > 0 ? $fechaEntrada : null,
                );

                AjusteItem::create([
                    'ajuste_id' => $ajuste->id,
                    'producto_id' => $producto->id,
                    'stock_anterior' => $antes,
                    'stock_nuevo' => (float) $nuevo,
                    'diferencia' => $diff,
                ]);
                $n++;
            }
        });

        return back()->with('success', "{$n} producto(s) ajustados.");
    }

    public function exportar(): StreamedResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $rows = DB::table('producto_sucursal as ps')
            ->join('productos as p', 'p.id', '=', 'ps.producto_id')
            ->where('ps.sucursal_id', $sucursalId)
            ->where('p.activo', true)
            ->orderBy('p.descripcion')
            ->get(['p.codigo_barras', 'p.descripcion', 'ps.stock', 'ps.minimo', 'ps.maximo', 'p.precio_costo', 'p.precio_venta']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Codigo', 'Descripcion', 'Stock', 'Minimo', 'Maximo', 'Costo', 'Venta', 'Valor Costo']);
            foreach ($rows as $r) {
                fputcsv($out, [$r->codigo_barras, $r->descripcion, $r->stock, $r->minimo, $r->maximo, $r->precio_costo, $r->precio_venta, round((float) $r->stock * (float) $r->precio_costo, 2)]);
            }
            fclose($out);
        }, 'inventario.csv', ['Content-Type' => 'text/csv']);
    }

    private function filtrarExistencias($query, Request $request, string $filtro, int $sucursalId)
    {
        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(fn ($w) => $w->where('p.descripcion', 'like', "%{$q}%")
                ->orWhere('p.codigo_barras', 'like', "%{$q}%"));
        }
        if ($depto = (int) $request->query('departamento_id', 0)) {
            $query->where('p.departamento_id', $depto);
        }
        if ($prov = (int) $request->query('proveedor_id', 0)) {
            $query->where('p.proveedor_id', $prov);
        }
        if ($filtro === 'low_stock') {
            $query->where('p.usa_inventario', true)
                ->where('p.tipo_venta', '<>', 'paquete')
                ->whereColumn('ps.stock', '<=', 'ps.minimo')
                ->where('ps.minimo', '>', 0);
        } elseif ($filtro === 'expiring') {
            $meses = max(1, (int) ($this->configuracion->get('alerta_vencimiento_meses', '1', $sucursalId) ?: 1));
            $limite = now()->addMonths($meses)->toDateString();
            $query->whereExists(function ($sub) use ($sucursalId, $limite) {
                $sub->selectRaw('1')->from('stock_lotes as l')
                    ->whereColumn('l.producto_id', 'p.id')
                    ->where('l.sucursal_id', $sucursalId)
                    ->where('l.cantidad', '>', 0)
                    ->whereDate('l.fecha_vencimiento', '<=', $limite);
            });
        }

        return $query;
    }

    private function porPagina(Request $request): int
    {
        $l = (int) $request->query('limit', 10);

        return in_array($l, [10, 25, 50, 100], true) ? $l : 10;
    }
}
