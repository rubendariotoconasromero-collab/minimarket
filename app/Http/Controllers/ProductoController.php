<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Departamento;
use App\Models\Pesaje;
use App\Models\Producto;
use App\Models\ProductoComponente;
use App\Models\ProductoPrecioExtra;
use App\Models\Promocion;
use App\Models\Proveedor;
use App\Models\Sucursal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductoController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $porPagina = $this->porPagina($request);
        $estado = $request->query('estado', 'activos');

        $query = Producto::query()
            ->select('p.*', 'ps.stock', 'ps.minimo', 'ps.maximo', 'ps.fecha_vencimiento', 'd.nombre as departamento', 'pr.nombre as proveedor')
            ->from('productos as p')
            ->leftJoin('producto_sucursal as ps', fn ($j) => $j->on('ps.producto_id', '=', 'p.id')->where('ps.sucursal_id', $sucursalId))
            ->leftJoin('departamentos as d', 'd.id', '=', 'p.departamento_id')
            ->leftJoin('proveedores as pr', 'pr.id', '=', 'p.proveedor_id');

        if ($estado === 'activos') {
            $query->where('p.activo', true);
        } elseif ($estado === 'inactivos') {
            $query->where('p.activo', false);
        }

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

        $productos = $query->orderBy('p.descripcion')
            ->paginate($porPagina)
            ->withQueryString();

        $productos->getCollection()->transform(function ($p) use ($sucursalId) {
            $promo = Promocion::where('producto_id', $p->id)->orderByDesc('id')->get()
                ->first(fn ($promo) => $promo->aplicaHoy());

            $p->precio_vigente = $promo
                ? $promo->precioConPromocion((float) $p->precio_venta)
                : (float) $p->precio_venta;
            $p->n_componentes = ProductoComponente::where('paquete_id', $p->id)->count();
            $p->stock_calculado = $p->tipo_venta === 'paquete' && $p->n_componentes > 0;
            if ($p->stock_calculado) {
                $p->stock = $this->stock->disponibleParaVenta(Producto::findOrFail($p->id), $sucursalId);
            }

            return $p;
        });

        $promociones = DB::table('promociones as pr')
            ->join('productos as p', 'p.id', '=', 'pr.producto_id')
            ->select('pr.*', 'p.descripcion as producto')
            ->orderByDesc('pr.id')
            ->limit(50)
            ->get();

        return Inertia::render('Productos/Index', [
            'productos' => $productos,
            'filtros' => [
                'q' => $q ?? '',
                'departamento_id' => (int) $request->query('departamento_id', 0),
                'proveedor_id' => (int) $request->query('proveedor_id', 0),
                'limit' => $porPagina,
                'estado' => $estado,
            ],
            'departamentos' => Departamento::orderBy('nombre')->get(['id', 'nombre']),
            'proveedores' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'promociones' => $promociones,
            'productosSelect' => Producto::where('activo', true)->orderBy('descripcion')
                ->limit(500)->get(['id', 'descripcion']),
            'totalActivos' => Producto::where('activo', true)->count(),
            'sucursalActualId' => $sucursalId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $producto = new Producto();
        $this->guardar($request, $producto);

        return redirect()->route('productos.index')->with('success', 'Producto creado correctamente.');
    }

    public function update(Request $request, Producto $producto): RedirectResponse
    {
        $this->guardar($request, $producto);

        return redirect()->route('productos.index')->with('success', 'Producto actualizado.');
    }

    public function destroy(Producto $producto): RedirectResponse
    {
        $producto->update(['activo' => false]);

        return back()->with('success', 'Producto desactivado.');
    }

    public function activar(Producto $producto): RedirectResponse
    {
        $producto->update(['activo' => true]);

        return back()->with('success', 'Producto activado.');
    }

    public function kardex(Request $request, Producto $producto): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();

        $movimientos = DB::table('movimientos_kardex as k')
            ->leftJoin('usuarios as u', 'u.id', '=', 'k.usuario_id')
            ->select('k.*', 'u.nombre as usuario')
            ->where('k.producto_id', $producto->id)
            ->where('k.sucursal_id', $sucursalId)
            ->orderByDesc('k.id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Productos/Kardex', [
            'producto' => ['id' => $producto->id, 'descripcion' => $producto->descripcion, 'codigo_barras' => $producto->codigo_barras],
            'movimientos' => $movimientos,
        ]);
    }

    public function actualizacionMasiva(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:productos,id'],
            'precio_costo' => ['nullable', 'numeric', 'min:0'],
            'precio_venta' => ['nullable', 'numeric', 'min:0'],
            'precio_mayoreo' => ['nullable', 'numeric', 'min:0'],
            'departamento_id' => ['nullable', 'integer', 'exists:departamentos,id'],
        ]);

        $ids = array_map('intval', $datos['ids']);
        $sets = [];
        foreach (['precio_costo', 'precio_venta', 'precio_mayoreo'] as $col) {
            if ($request->filled($col)) {
                $sets[$col] = $datos[$col];
            }
        }
        if (! empty($datos['departamento_id'])) {
            $sets['departamento_id'] = $datos['departamento_id'];
        }

        if ($sets) {
            Producto::whereIn('id', $ids)->update($sets);
        }

        return back()->with('success', count($ids) . ' producto(s) actualizados.');
    }

    public function eliminarVarios(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:productos,id'],
        ]);

        $n = Producto::whereIn('id', array_map('intval', $datos['ids']))->update(['activo' => false]);

        return back()->with('success', $n . ' producto(s) desactivados.');
    }

    public function importar(Request $request): RedirectResponse
    {
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $fh = fopen($request->file('archivo')->getRealPath(), 'r');
        $n = 0;
        $primera = true;

        DB::transaction(function () use ($fh, &$n, &$primera, $sucursalId, $request) {
            while (($row = fgetcsv($fh, 0, ',')) !== false) {
                if ($primera) {
                    $primera = false;
                    if (isset($row[1]) && stripos((string) $row[1], 'desc') !== false) {
                        continue;
                    }
                }
                if (count($row) < 2 || trim((string) $row[1]) === '') {
                    continue;
                }
                $codigo = trim((string) ($row[0] ?? '')) ?: null;
                if ($codigo !== null && (Producto::where('codigo_barras', $codigo)->exists()
                    || Pesaje::where('codigo', $codigo)->exists())) {
                    continue;
                }

                $p = Producto::create([
                    'codigo_barras' => $codigo,
                    'descripcion' => trim((string) $row[1]),
                    'precio_costo' => (float) ($row[2] ?? 0),
                    'precio_venta' => (float) ($row[3] ?? 0),
                    'precio_mayoreo' => (float) ($row[4] ?? 0),
                    'tipo_venta' => 'unidad',
                    'usa_inventario' => true,
                    'usa_vencimiento' => false,
                    'activo' => true,
                ]);

                $stock = (float) ($row[5] ?? 0);
                if ($stock != 0.0) {
                    $this->stock->mover($p->id, $sucursalId, $stock, 'inicial', 'Importación CSV', 'IMPORT', $request->user()->id);
                }
                $n++;
            }
        });
        fclose($fh);

        return back()->with('success', "Se importaron {$n} productos.");
    }

    public function exportar(): StreamedResponse
    {
        $productos = Producto::query()
            ->join('departamentos as d', 'd.id', '=', 'productos.departamento_id', 'left')
            ->join('proveedores as pr', 'pr.id', '=', 'productos.proveedor_id', 'left')
            ->select('productos.codigo_barras', 'productos.descripcion', 'd.nombre as departamento', 'pr.nombre as proveedor', 'productos.precio_costo', 'productos.precio_venta', 'productos.precio_mayoreo', 'productos.tipo_venta')
            ->where('productos.activo', true)
            ->orderBy('productos.descripcion')
            ->get();

        return response()->streamDownload(function () use ($productos) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Codigo', 'Descripcion', 'Departamento', 'Proveedor', 'Costo', 'Venta', 'Mayoreo', 'Tipo']);
            foreach ($productos as $p) {
                fputcsv($out, [
                    $p->codigo_barras, $p->descripcion, $p->departamento, $p->proveedor,
                    $p->precio_costo, $p->precio_venta, $p->precio_mayoreo, $p->tipo_venta,
                ]);
            }
            fclose($out);
        }, 'productos.csv', ['Content-Type' => 'text/csv']);
    }

    public function plantilla(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['codigo_barras', 'descripcion', 'precio_costo', 'precio_venta', 'precio_mayoreo', 'stock_inicial']);
            fputcsv($out, ['775000000099', 'Producto de ejemplo', '10.00', '15.00', '14.00', '50']);
            fclose($out);
        }, 'plantilla_productos.csv', ['Content-Type' => 'text/csv']);
    }

    private function guardar(Request $request, Producto $producto): void
    {
        $esNuevo = ! $producto->exists;
        $sucursalId = $this->configuracion->sucursalActualId();

        $datos = $request->validate([
            'descripcion' => ['required', 'string', 'max:255'],
            'codigo_barras' => [
                'nullable', 'string', 'max:80',
                Rule::unique('productos', 'codigo_barras')->ignore($producto->id),
                Rule::unique('pesajes', 'codigo'),
            ],
            'departamento_id' => ['nullable', 'integer', 'exists:departamentos,id'],
            'proveedor_id' => ['nullable', 'integer', 'exists:proveedores,id'],
            'precio_costo' => ['required', 'numeric', 'min:0'],
            'precio_venta' => ['required', 'numeric', 'min:0'],
            'precio_mayoreo' => ['nullable', 'numeric', 'min:0'],
            'tipo_venta' => ['required', 'in:unidad,granel,paquete'],
            'usa_inventario' => ['nullable', 'boolean'],
            'usa_vencimiento' => ['nullable', 'boolean'],
            'imagen_url' => ['nullable', 'string', 'max:255'],
            'imagen_actual' => ['nullable', 'string', 'max:255'],
            'imagen_file' => ['nullable', 'image', 'max:2048'],
            'existencia' => ['nullable', 'numeric'],
            'minimo' => ['nullable', 'numeric', 'min:0'],
            'maximo' => ['nullable', 'numeric', 'min:0'],
            'fecha_vencimiento' => ['nullable', 'date'],
            'fecha_vencimiento_inicial' => ['nullable', 'date'],
            'crear_en_todas' => ['nullable', 'boolean'],
            'precios_extra' => ['nullable', 'array'],
            'precios_extra.*.nombre' => ['nullable', 'string', 'max:120'],
            'precios_extra.*.multiplicador' => ['nullable', 'numeric', 'gt:0'],
            'precios_extra.*.precio' => ['nullable', 'numeric', 'min:0'],
            'componentes' => ['nullable', 'array'],
            'componentes.*.componente_id' => ['nullable', 'integer', 'exists:productos,id'],
            'componentes.*.cantidad' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $usaInventario = $request->boolean('usa_inventario', true);
        $usaVencimiento = $request->boolean('usa_vencimiento', false);
        $existencia = (float) ($datos['existencia'] ?? 0);

        if ($esNuevo && $usaInventario && $usaVencimiento && $existencia > 0 && empty($datos['fecha_vencimiento_inicial'] ?? $datos['fecha_vencimiento'] ?? null)) {
            throw ValidationException::withMessages([
                'fecha_vencimiento_inicial' => 'La fecha de vencimiento del lote inicial es obligatoria para productos con vencimiento.',
            ]);
        }

        if ($request->hasFile('imagen_file')) {
            $path = $request->file('imagen_file')->store('uploads/productos', 'public');
            $imagen = '/storage/' . $path;
        } elseif (! empty($datos['imagen_url'] ?? null)) {
            $imagen = $datos['imagen_url'];
        } else {
            $imagen = $producto->imagen ?? ($datos['imagen_actual'] ?? '');
        }

        DB::transaction(function () use ($request, $producto, $datos, $usaInventario, $usaVencimiento, $imagen, $sucursalId, $esNuevo, $existencia) {
            $producto->fill([
                'codigo_barras' => ($datos['codigo_barras'] ?? '') !== '' ? $datos['codigo_barras'] : null,
                'descripcion' => $datos['descripcion'],
                'departamento_id' => $datos['departamento_id'] ?? null,
                'proveedor_id' => $datos['proveedor_id'] ?? null,
                'precio_costo' => $datos['precio_costo'],
                'precio_venta' => $datos['precio_venta'],
                'precio_mayoreo' => $datos['precio_mayoreo'] ?? 0,
                'tipo_venta' => $datos['tipo_venta'],
                'usa_inventario' => $usaInventario,
                'usa_vencimiento' => $usaVencimiento,
                'imagen' => $imagen,
                'activo' => true,
            ]);
            $producto->save();

            // Precios adicionales (reemplazo total)
            ProductoPrecioExtra::where('producto_id', $producto->id)->delete();
            foreach (($datos['precios_extra'] ?? []) as $extra) {
                if (trim((string) ($extra['nombre'] ?? '')) === '') {
                    continue;
                }
                ProductoPrecioExtra::create([
                    'producto_id' => $producto->id,
                    'nombre' => trim((string) $extra['nombre']),
                    'multiplicador' => (float) ($extra['multiplicador'] ?? 1),
                    'precio' => (float) ($extra['precio'] ?? 0),
                ]);
            }

            // Componentes del paquete (reemplazo total)
            ProductoComponente::where('paquete_id', $producto->id)->delete();
            if ($datos['tipo_venta'] === 'paquete') {
                foreach (($datos['componentes'] ?? []) as $comp) {
                    $cid = (int) ($comp['componente_id'] ?? 0);
                    if ($cid > 0 && $cid !== (int) $producto->id) {
                        ProductoComponente::create([
                            'paquete_id' => $producto->id,
                            'componente_id' => $cid,
                            'cantidad' => (float) ($comp['cantidad'] ?? 1),
                        ]);
                    }
                }
            }

            // Stock/min/max de sucursal(es)
            $destinos = $esNuevo && $request->boolean('crear_en_todas')
                ? Sucursal::where('activa', true)->pluck('id')->all()
                : [$sucursalId];

            foreach ($destinos as $ds) {
                $ps = $this->stock->asegurarProductoSucursal($producto->id, (int) $ds);
                $ps->minimo = (float) ($datos['minimo'] ?? $ps->minimo ?? 0);
                $ps->maximo = (float) ($datos['maximo'] ?? $ps->maximo ?? 0);

                if ($usaVencimiento && ! $esNuevo) {
                    // Con lotes vivos manda el próximo vencimiento del lote.
                    $ps->fecha_vencimiento = $this->stock->proximoVencimiento($producto->id, (int) $ds)
                        ?? ($datos['fecha_vencimiento'] ?? $ps->fecha_vencimiento);
                }
                $ps->save();

                if ($esNuevo && $existencia != 0.0 && $usaInventario) {
                    $fecha = $usaVencimiento
                        ? (($datos['fecha_vencimiento_inicial'] ?? null) ?: ($datos['fecha_vencimiento'] ?? null))
                        : null;
                    $this->stock->mover($producto->id, (int) $ds, $existencia, 'inicial', 'Existencia inicial al crear', 'SEED', $request->user()->id, $fecha);
                }
            }
        });
    }

    private function porPagina(Request $request): int
    {
        $l = (int) $request->query('limit', 10);

        return in_array($l, [10, 25, 50, 100], true) ? $l : 10;
    }
}
