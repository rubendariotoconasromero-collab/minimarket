<?php

namespace App\Http\Controllers\Api;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\StockLote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class BusquedaController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
    ) {}

    public function productos(Request $request): JsonResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $q = trim((string) $request->query('q', ''));
        $limit = $request->query('all') === '1'
            ? 5000
            : min(500, max(1, (int) $request->query('limit', 20)));

        $query = Producto::query()
            ->select('p.*', 'ps.stock as existencia', 'ps.minimo', 'ps.maximo')
            ->from('productos as p')
            ->leftJoin('producto_sucursal as ps', fn ($j) => $j->on('ps.producto_id', '=', 'p.id')->where('ps.sucursal_id', $sucursalId))
            ->where('p.activo', true);

        if ($q !== '') {
            $query->where(fn ($w) => $w->where('p.descripcion', 'like', "%{$q}%")
                ->orWhere('p.codigo_barras', 'like', "%{$q}%"));
        }
        if ($depto = (int) $request->query('departamento_id', 0)) {
            $query->where('p.departamento_id', $depto);
        }
        if ($prov = (int) $request->query('proveedor_id', 0)) {
            $query->where('p.proveedor_id', $prov);
        }
        if ($exclude = (int) $request->query('exclude', 0)) {
            $query->where('p.id', '<>', $exclude);
        }
        if ($request->query('no_packages') === '1') {
            $query->where('p.tipo_venta', '<>', 'paquete');
        }

        if ($request->query('sugeridos') === '1') {
            // Más vendidos: total vendido histórico (solo ventas completadas), luego nombre.
            $query->selectRaw(
                '(SELECT COALESCE(SUM(vi.cantidad),0) FROM venta_items vi JOIN ventas v ON v.id = vi.venta_id
                  WHERE vi.producto_id = p.id AND v.estado = "completada") as veces_vendido'
            )->orderByDesc('veces_vendido')->orderBy('p.descripcion');
        } else {
            $query->orderBy('p.descripcion');
        }

        $rows = $query->limit($limit)->get();
        $ids = $rows->pluck('id')->all();

        $extrasPorProducto = \App\Models\ProductoPrecioExtra::whereIn('producto_id', $ids)
            ->orderBy('id')->get()->groupBy('producto_id');
        $lotesPorProducto = StockLote::query()
            ->where('sucursal_id', $sucursalId)
            ->whereIn('producto_id', $ids)
            ->where('cantidad', '>', 0)
            ->orderBy('fecha_vencimiento')
            ->get(['id', 'producto_id', 'fecha_vencimiento', 'cantidad'])
            ->groupBy('producto_id');

        $hoy = now()->toDateString();
        $promos = Promocion::whereIn('producto_id', $ids)
            ->where('activa', true)
            ->where(fn ($w) => $w->whereNull('fecha_inicio')->orWhereDate('fecha_inicio', '<=', $hoy))
            ->where(fn ($w) => $w->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $hoy))
            ->orderByDesc('id')
            ->get()
            ->groupBy('producto_id');

        return response()->json($rows->map(function ($p) use ($extrasPorProducto, $lotesPorProducto, $promos, $sucursalId) {
            $promo = $promos->get($p->id)?->first();
            $tieneComponentes = $p->componentes()->exists();
            $existenciaCalculada = $p->tipo_venta === 'paquete' && $tieneComponentes;
            $existencia = $existenciaCalculada
                ? $this->stock->disponibleParaVenta($p, $sucursalId)
                : (float) ($p->existencia ?? 0);

            return [
                'id' => (int) $p->id,
                'codigo_barras' => $p->codigo_barras,
                'descripcion' => $p->descripcion,
                'departamento_id' => $p->departamento_id,
                'proveedor_id' => $p->proveedor_id,
                'precio_costo' => (float) $p->precio_costo,
                'precio_venta' => $promo ? $promo->precioConPromocion((float) $p->precio_venta) : (float) $p->precio_venta,
                'precio_mayoreo' => (float) $p->precio_mayoreo,
                'tipo_venta' => $p->tipo_venta,
                'usa_inventario' => (bool) $p->usa_inventario,
                'usa_vencimiento' => (bool) $p->usa_vencimiento,
                'imagen' => $p->imagen,
                'existencia' => $existencia,
                'existencia_calculada' => $existenciaCalculada,
                'minimo' => (float) ($p->minimo ?? 0),
                'maximo' => (float) ($p->maximo ?? 0),
                'tiene_componentes' => $tieneComponentes,
                'precios_adicionales' => $extrasPorProducto->get($p->id, collect())
                    ->map(fn ($x) => ['nombre' => $x->nombre, 'multiplicador' => (float) $x->multiplicador, 'precio' => (float) $x->precio])
                    ->values(),
                'lotes' => $lotesPorProducto->get($p->id, collect())
                    ->map(fn ($l) => ['id' => (int) $l->id, 'fecha_vencimiento' => $l->fecha_vencimiento->format('Y-m-d'), 'cantidad' => (float) $l->cantidad])
                    ->values(),
            ];
        })->values());
    }

    public function show(Producto $producto): JsonResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();

        $producto->load(['componentes']);
        $data = $producto->toArray();
        $data['precios_extra'] = $producto->preciosExtra;
        $data['stocks'] = \DB::table('producto_sucursal')
            ->where('producto_id', $producto->id)
            ->get(['sucursal_id', 'stock', 'minimo', 'maximo', 'fecha_vencimiento']);

        $stockCalculado = $producto->tipo_venta === 'paquete' && $producto->componentes->isNotEmpty();
        $data['stock_actual'] = $stockCalculado
            ? $this->stock->disponibleParaVenta($producto, $sucursalId)
            : (float) (\DB::table('producto_sucursal')
                ->where('producto_id', $producto->id)
                ->where('sucursal_id', $sucursalId)
                ->value('stock') ?? 0);
        $data['stock_calculado'] = $stockCalculado;

        return response()->json($data);
    }

    public function showCliente(int $cliente): JsonResponse
    {
        $row = \Illuminate\Support\Facades\DB::table('clientes')->where('id', $cliente)->first();
        if (! $row) {
            return response()->json(['error' => 'Cliente no encontrado'], 404);
        }

        return response()->json($row);
    }

    public function storeCliente(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:180'],
            'rfc' => ['nullable', 'string', 'max:40'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'string', 'max:160'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'limite_credito' => ['nullable', 'numeric', 'min:0'],
        ]);

        $id = \Illuminate\Support\Facades\DB::table('clientes')->insertGetId([
            'nombre' => $datos['nombre'],
            'rfc' => $datos['rfc'] ?? '',
            'telefono' => $datos['telefono'] ?? '',
            'email' => $datos['email'] ?? '',
            'direccion' => $datos['direccion'] ?? '',
            'limite_credito' => (float) ($datos['limite_credito'] ?? 0),
            'saldo_actual' => 0,
            'puntos' => 0,
            'activo' => 1,
        ]);

        return response()->json([
            'ok' => true,
            'cliente' => \Illuminate\Support\Facades\DB::table('clientes')->where('id', $id)->first(),
        ], 201);
    }

    public function clientes(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $limit = $request->query('all') === '1'
            ? 5000
            : min(500, max(1, (int) $request->query('limit', 20)));

        $builder = \Illuminate\Support\Facades\DB::table('clientes as c')
            ->select('c.*')
            ->where('c.activo', true);

        if ($q !== '') {
            $builder->where(fn ($w) => $w->where('c.nombre', 'like', "%{$q}%")
                ->orWhere('c.telefono', 'like', "%{$q}%")
                ->orWhere('c.rfc', 'like', "%{$q}%"));
        }

        return response()->json($builder->orderBy('c.nombre')->limit($limit)->get());
    }
}
