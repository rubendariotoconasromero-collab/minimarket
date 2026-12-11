<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Baja;
use App\Models\Producto;
use App\Models\StockLote;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BajaController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $desde = (string) $request->query('desde', '');
        $hasta = (string) $request->query('hasta', '');
        $cajeroFiltro = (int) $request->query('cajero_id', 0);

        $vencidos = DB::table('stock_lotes as l')
            ->join('productos as p', 'p.id', '=', 'l.producto_id')
            ->select('l.*', 'p.descripcion', 'p.codigo_barras', 'p.precio_costo', 'p.precio_venta')
            ->where('l.sucursal_id', $sucursalId)
            ->where('l.cantidad', '>', 0)
            ->whereDate('l.fecha_vencimiento', '<', today())
            ->orderBy('l.fecha_vencimiento')
            ->get();

        $excedente = $this->excedenteDisponible($sucursalId);

        $query = DB::table('bajas as b')
            ->join('productos as p', 'p.id', '=', 'b.producto_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'b.usuario_id')
            ->select('b.*', 'p.descripcion', 'u.nombre as usuario')
            ->where('b.sucursal_id', $sucursalId);
        if ($cajeroFiltro > 0) {
            $query->where('b.usuario_id', $cajeroFiltro);
        }
        if ($desde !== '') {
            $query->whereDate('b.created_at', '>=', $desde);
        }
        if ($hasta !== '') {
            $query->whereDate('b.created_at', '<=', $hasta);
        }
        $historial = $query->orderByDesc('b.id')->limit(100)->get();

        return Inertia::render('Bajas/Index', [
            'vencidos' => $vencidos,
            'excedenteDisponible' => $excedente['disponible'],
            'excedenteTotal' => $excedente['total'],
            'excedenteUsado' => $excedente['usado'],
            'historial' => $historial,
            'filtros' => [
                'desde' => $desde, 'hasta' => $hasta, 'cajero_id' => $cajeroFiltro,
            ],
            'cajeros' => User::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'producto_id' => ['required', 'exists:productos,id'],
            'stock_lote_id' => ['nullable', 'integer', 'exists:stock_lotes,id'],
            'cantidad' => ['required', 'numeric', 'gt:0'],
            'motivo' => ['nullable', 'string', 'max:255'],
            'tipo_baja' => ['required', 'in:vencido,comercial'],
            'basado_en' => ['nullable', 'in:costo,venta'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $producto = Producto::findOrFail($datos['producto_id']);
        $cantidad = (float) $datos['cantidad'];
        $basadoEn = $datos['basado_en'] ?? 'costo';
        $precioUnitario = $basadoEn === 'venta' ? (float) $producto->precio_venta : (float) $producto->precio_costo;
        $monto = round($cantidad * $precioUnitario, 2);
        $esComercial = $datos['tipo_baja'] === 'comercial';
        $excedenteUsado = 0.0;

        DB::transaction(function () use ($datos, $sucursalId, $producto, $cantidad, $basadoEn, $precioUnitario, $monto, $esComercial, &$excedenteUsado, $request) {
            $motivo = $datos['motivo'] ?? ($esComercial ? 'Baja comercial' : 'Producto vencido');

            if (! empty($datos['stock_lote_id'])) {
                $lote = StockLote::where('id', $datos['stock_lote_id'])
                    ->where('producto_id', $producto->id)
                    ->where('sucursal_id', $sucursalId)
                    ->lockForUpdate()
                    ->first();
                if (! $lote) {
                    throw ValidationException::withMessages(['producto_id' => 'El lote indicado no pertenece a este producto/sucursal.']);
                }
                if ($cantidad > (float) $lote->cantidad + 0.0001) {
                    throw ValidationException::withMessages(['cantidad' => 'La cantidad supera el stock del lote (' . $lote->cantidad . ').']);
                }
                $this->stock->fijarCantidadLote($lote->id, (float) $lote->cantidad - $cantidad, $motivo, 'BAJA', $request->user()->id);
            } else {
                $disp = $this->stock->stockActual($producto->id, $sucursalId);
                if ($cantidad > $disp + 0.0001) {
                    throw ValidationException::withMessages(['cantidad' => 'La cantidad supera el stock disponible (' . $disp . ').']);
                }
                $this->stock->mover($producto->id, $sucursalId, -$cantidad, 'baja', $motivo, 'BAJA', $request->user()->id);
            }

            if ($esComercial) {
                $excedente = $this->excedenteDisponible($sucursalId);
                if ($monto > $excedente['disponible'] + 0.009) {
                    throw ValidationException::withMessages([
                        'cantidad' => 'Excedente de caja insuficiente para esta baja (disponible Bs ' . number_format($excedente['disponible'], 2) . ')',
                    ]);
                }
                $excedenteUsado = $monto;
            }

            Baja::create([
                'producto_id' => $producto->id,
                'sucursal_id' => $sucursalId,
                'cantidad' => $cantidad,
                'motivo' => $motivo,
                'costo_unitario' => $precioUnitario,
                'monto_excedente_usado' => $excedenteUsado,
                'basado_en' => $basadoEn,
                'usuario_id' => $request->user()->id,
            ]);
        });

        return back()->with('success', 'Baja registrada por Bs ' . number_format($monto, 2) . '.');
    }

    /** @return array{total: float, usado: float, disponible: float} */
    private function excedenteDisponible(int $sucursalId): array
    {
        $total = (float) (DB::table('caja_turnos')
            ->where('sucursal_id', $sucursalId)
            ->where('estado', 'cerrada')
            ->where('diferencia', '>', 0)
            ->sum('diferencia') ?? 0);

        $usado = (float) (DB::table('bajas')->where('sucursal_id', $sucursalId)->sum('monto_excedente_usado') ?? 0);

        return [
            'total' => $total,
            'usado' => $usado,
            'disponible' => max(0.0, $total - $usado),
        ];
    }
}
