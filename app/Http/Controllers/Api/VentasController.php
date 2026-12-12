<?php

namespace App\Http\Controllers\Api;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Ventas\VentasService;
use App\Models\Venta;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class VentasController extends Controller
{
    public function __construct(
        private readonly VentasService $ventas,
        private readonly ConfiguracionService $configuracion,
    ) {}

    private function reglasDetalle(): array
    {
        return [
            'sucursal_id' => ['nullable', 'integer', 'exists:sucursales,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => ['required', 'integer'],
            'items.*.pesaje_codigo' => ['sometimes', 'required', 'string', 'regex:/^98(?:[0-9]{2}){2,7}$/D', 'distinct:strict'],
            'items.*.gramos' => ['sometimes', 'integer', 'min:1'],
            'items.*.importe' => ['sometimes', 'numeric', 'min:0'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'items.*.precio' => ['required', 'numeric', 'min:0'],
            'items.*.descuento' => ['nullable', 'numeric', 'min:0'],
            'items.*.precio_extra_nombre' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function validarPesajes(Request $request): JsonResponse
    {
        $datos = $request->validate($this->reglasDetalle());
        try {
            $subtotal = $this->ventas->validarPesajes($datos['items'], $this->configuracion->sucursalActualId());
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'subtotal' => $subtotal]);
    }

    public function store(Request $request): JsonResponse
    {
        $conPesajes = collect($request->input('items'))->contains(
            fn ($item) => isset($item['pesaje_codigo'])
        );
        $datos = $request->validate($this->reglasDetalle() + [
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'metodo_pago' => ['required', 'in:efectivo,qr,mixto,tarjeta,credito'],
            'pago_recibido' => ['nullable', 'numeric', 'min:0'],
            'pagos' => ['nullable', 'array'],
            'pagos.efectivo' => ['nullable', 'numeric', 'min:0'],
            'pagos.qr' => ['nullable', 'numeric', 'min:0'],
            'pagos.tarjeta' => ['nullable', 'numeric', 'min:0'],
            'pagos.credito' => ['nullable', 'numeric', 'min:0'],
            'descuento_global' => ['nullable', 'numeric', 'min:0'],
            'usar_puntos' => ['nullable', 'boolean'],
            'puntos_a_usar' => ['nullable', 'integer', 'min:0'],
            'agregar_iva' => ['nullable', 'boolean'],
            'qr_id' => ['nullable', 'string', 'max:80'],
            'nota' => ['nullable', 'string', 'max:255'],
            'cotizacion_id' => ['nullable', 'integer'],
            'client_uuid' => $conPesajes ? ['required', 'uuid'] : ['nullable', 'string', 'max:64'],
            'session_id' => ['nullable', 'string', 'max:80'],
        ]);

        $datos['sucursal_id'] = $datos['sucursal_id'] ?? $this->configuracion->sucursalActualId();

        try {
            $resultado = $this->ventas->cobrar($datos, $request->user());
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $venta = $resultado['venta'];

        return response()->json([
            'ok' => true,
            'venta_id' => $venta->id,
            'folio' => $venta->folio,
            'total' => (float) $venta->total,
            'cambio' => (float) $venta->cambio,
            'puntos_ganados' => (int) $venta->puntos_ganados,
            'caja_autoabierta' => $resultado['caja_autoabierta'],
            'duplicada' => $resultado['duplicada'] ?? false,
        ]);
    }

    public function hoy(): JsonResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();

        $rows = DB::table('ventas as v')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
            ->leftJoin('venta_items as vi', 'vi.venta_id', '=', 'v.id')
            ->select('v.id', 'v.folio', 'v.metodo_pago', 'v.total', 'v.estado', 'v.created_at', 'c.nombre as cliente_nombre', DB::raw('COUNT(vi.id) as n_items'))
            ->where('v.sucursal_id', $sucursalId)
            ->whereDate('v.created_at', today())
            ->groupBy('v.id', 'c.nombre')
            ->orderByDesc('v.id')
            ->limit(200)
            ->get();

        return response()->json($rows);
    }

    public function show(Venta $venta): JsonResponse
    {
        $row = DB::table('ventas as v')
            ->leftJoin('clientes as c', 'c.id', '=', 'v.cliente_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'v.cajero_id')
            ->select('v.*', 'c.nombre as cliente_nombre', 'u.nombre as cajero_nombre')
            ->where('v.id', $venta->id)
            ->first();

        if (! $row) {
            return response()->json(['error' => 'Venta no encontrada'], 404);
        }

        $items = DB::table('venta_items as vi')
            ->leftJoin('pesajes as p', 'p.venta_item_id', '=', 'vi.id')
            ->select('vi.*', 'p.codigo as pesaje_codigo', DB::raw('COALESCE((SELECT SUM(cantidad) FROM devoluciones dv WHERE dv.venta_item_id = vi.id),0) as devuelto'))
            ->where('venta_id', $venta->id)
            ->get();

        $totalDev = (float) (DB::table('devoluciones')->where('venta_id', $venta->id)->sum('monto') ?? 0);
        $data = (array) $row;
        unset($data['hash_solicitud'], $data['client_uuid']);
        $data['items'] = $items;
        $data['total_devoluciones'] = $totalDev;
        $data['total_neto'] = round((float) $row->total - $totalDev, 2);

        return response()->json($data);
    }

    public function devolver(Request $request, Venta $venta): JsonResponse
    {
        $datos = $request->validate([
            'venta_item_id' => ['required', 'integer'],
            'cantidad' => ['required', 'numeric', 'gt:0'],
            'motivo' => ['nullable', 'string', 'max:180'],
            'metodo_pago' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $monto = $this->ventas->devolver(
                $venta,
                (int) $datos['venta_item_id'],
                (float) $datos['cantidad'],
                (string) ($datos['motivo'] ?? ''),
                $request->user(),
                $datos['metodo_pago'] ?? null,
            );
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'monto' => $monto]);
    }

    public function cancelar(Request $request, Venta $venta): JsonResponse
    {
        $datos = $request->validate([
            'pin' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $this->ventas->cancelar($venta, $datos['pin'] ?? null, $request->user());
        } catch (DomainException $e) {
            $code = str_contains($e->getMessage(), 'PIN') ? 403 : 422;

            return response()->json(['error' => $e->getMessage()], $code);
        }

        return response()->json(['ok' => true]);
    }
}
