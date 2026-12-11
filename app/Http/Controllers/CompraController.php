<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Compra;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use App\Models\User;
use App\Support\FolioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CompraController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
        private readonly FolioService $folios,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalFiltro = $request->user()->esAdmin()
            ? (int) $request->query('sucursal_id', 0)
            : $this->configuracion->sucursalActualId();
        $cajeroFiltro = (int) $request->query('cajero_id', 0);
        $desde = (string) $request->query('desde', '');
        $hasta = (string) $request->query('hasta', '');
        $tab = (string) $request->query('tab', 'recibidas');

        $queryC = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'p.id', '=', 'c.proveedor_id')
            ->join('sucursales as s', 's.id', '=', 'c.sucursal_id')
            ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
            ->select('c.*', 'p.nombre as proveedor', 's.nombre as sucursal', 'u.nombre as usuario',
                DB::raw('(SELECT COUNT(*) FROM compra_items ci WHERE ci.compra_id = c.id) as n_items'),
                DB::raw('(SELECT COALESCE(SUM(ci.cantidad),0) FROM compra_items ci WHERE ci.compra_id = c.id) as cant_total'))
            ->orderByDesc('c.id')
            ->limit(100);
        if ($sucursalFiltro > 0) {
            $queryC->where('c.sucursal_id', $sucursalFiltro);
        }
        if ($cajeroFiltro > 0) {
            $queryC->where('c.usuario_id', $cajeroFiltro);
        }
        if ($desde !== '') {
            $queryC->whereDate('c.created_at', '>=', $desde);
        }
        if ($hasta !== '') {
            $queryC->whereDate('c.created_at', '<=', $hasta);
        }
        $compras = $queryC->get();

        $sucursalActual = $this->configuracion->sucursalActualId();

        $ordenes = DB::table('ordenes_compra as o')
            ->join('proveedores as p', 'p.id', '=', 'o.proveedor_id')
            ->join('sucursales as s', 's.id', '=', 'o.sucursal_id')
            ->join('usuarios as u', 'u.id', '=', 'o.usuario_id')
            ->select('o.*', 'p.nombre as proveedor', 's.nombre as sucursal', 'u.nombre as usuario',
                DB::raw('(SELECT COUNT(*) FROM orden_items oi WHERE oi.orden_id = o.id) as n_items'))
            ->where('o.sucursal_id', $sucursalActual)
            ->orderByDesc('o.id')
            ->limit(100)
            ->get();

        $sugeridas = DB::table('producto_sucursal as ps')
            ->join('productos as p', 'p.id', '=', 'ps.producto_id')
            ->select('p.id', 'p.descripcion', 'p.codigo_barras', 'p.precio_costo', 'p.precio_venta',
                'ps.stock', 'ps.minimo', 'ps.maximo', 'ps.fecha_vencimiento', 'p.proveedor_id')
            ->where('ps.sucursal_id', $sucursalActual)
            ->where('p.activo', true)
            ->where('p.usa_inventario', true)
            ->where('p.tipo_venta', '<>', 'paquete')
            ->where(fn ($w) => $w
                ->where(fn ($q) => $q->where('ps.minimo', '>', 0)->whereColumn('ps.stock', '<=', 'ps.minimo'))
                ->orWhere('ps.stock', '<=', 0))
            ->orderBy('ps.stock')
            ->limit(100)
            ->get();

        $ordenRecibir = null;
        $ordenRecibirItems = [];
        if ($recibirId = (int) $request->query('recibir', 0)) {
            $row = DB::table('ordenes_compra as o')
                ->join('proveedores as p', 'p.id', '=', 'o.proveedor_id')
                ->select('o.*', 'p.nombre as proveedor')
                ->where('o.id', $recibirId)
                ->first();
            if ($row) {
                $ordenRecibir = (array) $row;
                $ordenRecibirItems = DB::table('orden_items as oi')
                    ->join('productos as pr', 'pr.id', '=', 'oi.producto_id')
                    ->select('oi.*', 'pr.descripcion', 'pr.usa_vencimiento')
                    ->where('oi.orden_id', $recibirId)
                    ->get();
            }
        }

        return Inertia::render('Compras/Index', [
            'tab' => $tab,
            'compras' => $compras,
            'ordenes' => $ordenes,
            'sugeridas' => $sugeridas,
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(),
            'sucursales' => Sucursal::orderBy('nombre')->get(['id', 'nombre']),
            'usuarios' => User::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'esAdmin' => $request->user()->esAdmin(),
            'filtros' => [
                'desde' => $desde, 'hasta' => $hasta,
                'sucursal_id' => $sucursalFiltro, 'cajero_id' => $cajeroFiltro,
            ],
            'ordenRecibir' => $ordenRecibir,
            'ordenRecibirItems' => $ordenRecibirItems,
        ]);
    }

    public function generarOrden(Request $request): RedirectResponse
    {
        $request->validate([
            'proveedor_id' => ['required', 'exists:proveedores,id'],
            'sel' => ['required', 'array', 'min:1'],
            'sel.*' => ['integer', 'exists:productos,id'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $items = [];
        foreach ((array) $request->input('sel', []) as $pid) {
            $cant = (float) $request->input('cantidad_' . ((int) $pid), 0);
            if ($cant <= 0) {
                continue;
            }
            $prod = Producto::find((int) $pid);
            if ($prod) {
                $items[] = ['producto_id' => $prod->id, 'cantidad' => $cant, 'costo' => (float) $prod->precio_costo];
            }
        }
        if (! $items) {
            return back()->with('error', 'Selecciona productos y cantidades para la orden.');
        }

        $this->crearOrden((int) $request->input('proveedor_id'), $sucursalId, $request->user()->id, $items);

        return redirect()->route('compras.index', ['tab' => 'ordenes'])->with('success', 'Orden de compra creada.');
    }

    public function crearOrdenManual(Request $request): RedirectResponse
    {
        $request->validate([
            'proveedor_id' => ['required', 'exists:proveedores,id'],
            'items_json' => ['required', 'string'],
        ]);

        $items = $this->decodificarItems((string) $request->input('items_json'));
        $this->crearOrden(
            (int) $request->input('proveedor_id'),
            $this->configuracion->sucursalActualId(),
            $request->user()->id,
            $items,
        );

        return redirect()->route('compras.index', ['tab' => 'ordenes'])->with('success', 'Orden de compra creada.');
    }

    public function recibirOrden(Request $request, int $ordenId): RedirectResponse
    {
        $orden = OrdenCompra::findOrFail($ordenId);
        if ($orden->estado !== 'pendiente') {
            return back()->with('error', 'La orden no existe o ya fue procesada.');
        }

        $sucursalId = $this->configuracion->sucursalActualId();
        $modo = (string) $this->configuracion->get('metodo_costeo', 'ultimo_costo', $sucursalId);

        DB::transaction(function () use ($request, $orden, $sucursalId, $modo) {
            $items = DB::table('orden_items')->where('orden_id', $orden->id)->get();
            $folioCompra = $this->folios->siguiente('C', 'compras', $sucursalId);

            $recibidos = [];
            $totalRecibido = 0.0;
            foreach ($items as $it) {
                $cant = max(0.0, (float) $request->input('rec_' . $it->id, $it->cantidad));
                $fecha = $request->input('fecha_' . $it->id) ?: null;
                $prod = Producto::find($it->producto_id);
                if ($cant > 0 && $prod && $prod->usa_vencimiento && ! $fecha
                    && ! $this->stock->proximoVencimiento($prod->id, $sucursalId)) {
                    throw ValidationException::withMessages([
                        'fecha_' . $it->id => 'Indica la fecha de vencimiento del lote recibido para "' . $prod->descripcion . '".',
                    ]);
                }
                $recibidos[] = [$it, $cant, $fecha];
                $totalRecibido += $cant * (float) $it->costo;
            }

            $compra = Compra::create([
                'folio' => $folioCompra,
                'proveedor_id' => $orden->proveedor_id,
                'sucursal_id' => $sucursalId,
                'usuario_id' => $request->user()->id,
                'orden_id' => $orden->id,
                'total' => $totalRecibido,
            ]);

            foreach ($recibidos as [$it, $cant, $fecha]) {
                if ($cant <= 0) {
                    continue;
                }
                DB::table('compra_items')->insert([
                    'compra_id' => $compra->id, 'producto_id' => $it->producto_id,
                    'cantidad' => $cant, 'costo' => $it->costo, 'subtotal' => $cant * (float) $it->costo,
                ]);
                $fechaEfectiva = $fecha ?: $this->stock->proximoVencimiento((int) $it->producto_id, $sucursalId);
                $this->stock->mover((int) $it->producto_id, $sucursalId, $cant, 'compra',
                    'Recepción orden ' . $orden->folio, 'COMPRA-' . $compra->id, $request->user()->id, $fechaEfectiva);
                $this->actualizarCosto($modo, (int) $it->producto_id, $sucursalId, (float) $it->costo, $cant);
            }

            $orden->update(['estado' => 'recibida', 'recibida_at' => now()]);
        });

        return redirect()->route('compras.index', ['tab' => 'recibidas'])
            ->with('success', 'Orden recibida y stock actualizado.');
    }

    public function cancelarOrden(int $ordenId): RedirectResponse
    {
        OrdenCompra::where('id', $ordenId)->where('estado', 'pendiente')->update(['estado' => 'cancelada']);

        return back()->with('success', 'Orden cancelada.');
    }

    public function compraDirecta(Request $request): RedirectResponse
    {
        $request->validate([
            'proveedor_id' => ['nullable', 'integer', 'exists:proveedores,id'],
            'notas' => ['nullable', 'string', 'max:500'],
            'items_json' => ['required', 'string'],
        ]);

        $items = $this->decodificarItems((string) $request->input('items_json'));
        $sucursalId = $this->configuracion->sucursalActualId();
        $modo = (string) $this->configuracion->get('metodo_costeo', 'ultimo_costo', $sucursalId);

        DB::transaction(function () use ($items, $sucursalId, $modo, $request) {
            $total = 0.0;
            foreach ($items as $it) {
                $total += ((float) $it['cantidad']) * ((float) $it['costo']);
            }

            $folio = $this->folios->siguiente('C', 'compras', $sucursalId);
            $compra = Compra::create([
                'folio' => $folio,
                'proveedor_id' => $request->input('proveedor_id') ?: null,
                'sucursal_id' => $sucursalId,
                'usuario_id' => $request->user()->id,
                'total' => $total,
                'notas' => (string) $request->input('notas', ''),
            ]);

            foreach ($items as $it) {
                $pid = (int) $it['producto_id'];
                $cant = (float) $it['cantidad'];
                $costo = (float) $it['costo'];
                $prod = Producto::find($pid);
                $fecha = $it['fecha_vencimiento'] ?? null;
                if ($prod && $prod->usa_vencimiento && $cant > 0 && ! $fecha
                    && ! $this->stock->proximoVencimiento($pid, $sucursalId)) {
                    throw ValidationException::withMessages([
                        'items_json' => 'Indica la fecha de vencimiento del lote para "' . $prod->descripcion . '".',
                    ]);
                }

                DB::table('compra_items')->insert([
                    'compra_id' => $compra->id, 'producto_id' => $pid,
                    'cantidad' => $cant, 'costo' => $costo, 'subtotal' => $cant * $costo,
                ]);
                $this->stock->mover($pid, $sucursalId, $cant, 'compra', 'Compra directa ' . $folio,
                    'COMPRA-' . $compra->id, $request->user()->id, $fecha);
                $this->actualizarCosto($modo, $pid, $sucursalId, $costo, $cant);
            }
        });

        return redirect()->route('compras.index', ['tab' => 'recibidas'])
            ->with('success', 'Compra registrada y stock actualizado.');
    }

    public function exportarOrden(int $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $orden = OrdenCompra::findOrFail($id);
        $proveedor = \App\Models\Proveedor::find($orden->proveedor_id);

        $rows = DB::table('orden_items as oi')
            ->join('productos as p', 'p.id', '=', 'oi.producto_id')
            ->select('oi.cantidad', 'oi.costo', 'oi.subtotal', 'p.descripcion')
            ->where('oi.orden_id', $id)
            ->get();

        return response()->streamDownload(function () use ($rows, $orden, $proveedor) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Orden', 'Proveedor', 'Fecha', 'Descripcion', 'Cantidad', 'Costo', 'Subtotal']);
            foreach ($rows as $r) {
                fputcsv($out, [$orden->folio, $proveedor?->nombre, $orden->created_at, $r->descripcion, $r->cantidad, $r->costo, $r->subtotal]);
            }
            fclose($out);
        }, 'orden_' . ($orden->folio ?? $id) . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function crearOrden(int $proveedorId, int $sucursalId, int $usuarioId, array $items): OrdenCompra
    {
        return DB::transaction(function () use ($proveedorId, $sucursalId, $usuarioId, $items) {
            $total = 0.0;
            foreach ($items as $it) {
                $total += ((float) $it['cantidad']) * ((float) $it['costo']);
            }
            $folio = $this->folios->siguiente('OC', 'ordenes_compra', $sucursalId);
            $orden = OrdenCompra::create([
                'folio' => $folio, 'proveedor_id' => $proveedorId,
                'sucursal_id' => $sucursalId, 'usuario_id' => $usuarioId, 'total' => $total,
            ]);
            foreach ($items as $it) {
                DB::table('orden_items')->insert([
                    'orden_id' => $orden->id, 'producto_id' => (int) $it['producto_id'],
                    'cantidad' => (float) $it['cantidad'], 'costo' => (float) $it['costo'],
                    'subtotal' => ((float) $it['cantidad']) * ((float) $it['costo']),
                ]);
            }

            return $orden;
        });
    }

    private function actualizarCosto(string $modo, int $productoId, int $sucursalId, float $nuevoCosto, float $cantidadComprada): void
    {
        $prod = Producto::find($productoId);
        if (! $prod) {
            return;
        }

        if ($modo === 'costo_promedio') {
            $stockAntes = max(0.0, $this->stock->stockActual($productoId, $sucursalId) - $cantidadComprada);
            $costoActual = (float) $prod->precio_costo;
            $promedio = $stockAntes > 0
                ? round(($stockAntes * $costoActual + $cantidadComprada * $nuevoCosto) / ($stockAntes + $cantidadComprada), 2)
                : $nuevoCosto;
            $prod->update(['precio_costo' => $promedio]);
        } else {
            $prod->update(['precio_costo' => $nuevoCosto]);
        }
    }

    /** @return list<array{producto_id: int, cantidad: float, costo: float, fecha_vencimiento?: ?string}> */
    private function decodificarItems(string $json): array
    {
        $items = json_decode($json, true);
        if (! is_array($items) || ! $items) {
            throw ValidationException::withMessages(['items_json' => 'Agrega ítems válidos a la compra/orden.']);
        }

        $out = [];
        foreach ($items as $it) {
            if (empty($it['producto_id']) || (float) ($it['cantidad'] ?? 0) <= 0) {
                continue;
            }
            $out[] = [
                'producto_id' => (int) $it['producto_id'],
                'cantidad' => (float) $it['cantidad'],
                'costo' => (float) ($it['costo'] ?? 0),
                'fecha_vencimiento' => $it['fecha_vencimiento'] ?? null,
            ];
        }
        if (! $out) {
            throw ValidationException::withMessages(['items_json' => 'Agrega ítems válidos a la compra/orden.']);
        }

        return $out;
    }
}
