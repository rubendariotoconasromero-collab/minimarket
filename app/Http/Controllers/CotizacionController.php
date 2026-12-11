<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\CotizacionItem;
use App\Support\FolioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CotizacionController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly FolioService $folios,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $tab = $request->query('tab', 'nueva');
        $q = trim((string) $request->query('q', ''));
        $porPagina = $this->porPagina($request);

        $query = Cotizacion::query()->from('cotizaciones as c')
            ->join('usuarios as u', 'u.id', '=', 'c.usuario_id')
            ->select('c.*', 'u.nombre as usuario')
            ->where('c.sucursal_id', $sucursalId);
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('c.folio', 'like', "%{$q}%")
                ->orWhere('c.cliente_nombre', 'like', "%{$q}%"));
        }
        $historial = $query->orderByDesc('c.id')->paginate($porPagina)->withQueryString();

        $cotVer = null;
        $cotItemsVer = [];
        if ($verId = (int) $request->query('id', 0)) {
            $cotVer = Cotizacion::find($verId);
            if ($cotVer) {
                $cotItemsVer = CotizacionItem::where('cotizacion_id', $verId)->get();
            }
        }

        return Inertia::render('Cotizaciones/Index', [
            'tab' => $tab,
            'historial' => $historial,
            'filtros' => ['q' => $q, 'limit' => $porPagina],
            'cotVer' => $cotVer,
            'cotItemsVer' => $cotItemsVer,
            'nombreNegocio' => $this->configuracion->get('nombre_negocio', 'Minimarket', $sucursalId),
            'ticketPie' => $this->configuracion->get('ticket_pie', '¡Gracias por su compra!', $sucursalId),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $request->input('cliente_id')) {
            $request->merge(['cliente_id' => null]);
        }

        $request->validate([
            'items_json' => ['required', 'string'],
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'cliente_nombre' => ['nullable', 'string', 'max:180'],
            'vigencia_dias' => ['nullable', 'integer', 'min:1', 'max:365'],
            'condiciones' => ['nullable', 'string', 'max:500'],
            'descuento_tipo' => ['nullable', 'in:monto,porcentaje'],
            'descuento_global' => ['nullable', 'numeric', 'min:0'],
        ]);

        $items = json_decode((string) $request->input('items_json'), true);
        if (! is_array($items) || ! $items) {
            throw ValidationException::withMessages(['items_json' => 'Agrega productos a la cotización.']);
        }

        $sucursalId = $this->configuracion->sucursalActualId();
        $clienteId = $request->input('cliente_id') ? (int) $request->input('cliente_id') : null;
        $clienteNombre = (string) $request->input('cliente_nombre', '');
        if ($clienteId) {
            $clienteNombre = (string) (Cliente::find($clienteId)?->nombre ?? $clienteNombre);
        }

        $subtotal = 0.0;
        foreach ($items as $it) {
            $subtotal += round(((float) ($it['precio'] ?? 0)) * ((float) ($it['cantidad'] ?? 0)) - ((float) ($it['descuento'] ?? 0)), 2);
        }
        $descuentoGlobal = max(0.0, (float) $request->input('descuento_global', 0));
        if ($request->input('descuento_tipo') === 'porcentaje') {
            $descuentoGlobal = round($subtotal * $descuentoGlobal / 100, 2);
        }
        $total = max(0.0, round($subtotal - $descuentoGlobal, 2));
        $vigencia = max(1, (int) $request->input('vigencia_dias', 7));

        $cotId = DB::transaction(function () use ($items, $sucursalId, $clienteId, $clienteNombre, $vigencia, $request, $subtotal, $descuentoGlobal, $total) {
            $folio = $this->folios->siguiente('COT', 'cotizaciones', $sucursalId);
            $cot = Cotizacion::create([
                'folio' => $folio,
                'sucursal_id' => $sucursalId,
                'usuario_id' => $request->user()->id,
                'cliente_id' => $clienteId,
                'cliente_nombre' => $clienteNombre,
                'vigencia_dias' => $vigencia,
                'condiciones' => (string) $request->input('condiciones', ''),
                'descuento_global' => $descuentoGlobal,
                'subtotal' => $subtotal,
                'total' => $total,
                'estado' => 'pendiente',
                'vence_at' => now()->addDays($vigencia)->toDateString(),
            ]);

            foreach ($items as $it) {
                $cant = (float) ($it['cantidad'] ?? 0);
                $precio = (float) ($it['precio'] ?? 0);
                $desc = (float) ($it['descuento'] ?? 0);
                CotizacionItem::create([
                    'cotizacion_id' => $cot->id,
                    'producto_id' => ! empty($it['producto_id']) ? (int) $it['producto_id'] : null,
                    'descripcion' => (string) ($it['descripcion'] ?? ''),
                    'cantidad' => $cant,
                    'precio_unitario' => $precio,
                    'descuento' => $desc,
                    'importe' => round($cant * $precio - $desc, 2),
                    'tipo_precio' => (string) ($it['tipo_precio'] ?? 'normal'),
                ]);
            }

            return $cot->id;
        });

        return redirect()->route('cotizaciones.index', ['tab' => 'historial', 'id' => $cotId])
            ->with('success', 'Cotización guardada por Bs ' . number_format($total, 2) . '.');
    }

    public function vender(Cotizacion $cotizacion): RedirectResponse
    {
        return redirect()->route('ventas.index', ['cotizacion' => $cotizacion->id])
            ->with('success', 'Cotización cargada en Ventas.');
    }

    public function destroy(Cotizacion $cotizacion): RedirectResponse
    {
        if ($cotizacion->estado === 'pendiente') {
            $cotizacion->delete();
        }

        return back()->with('success', 'Cotización eliminada.');
    }

    private function porPagina(Request $request): int
    {
        $l = (int) $request->query('limit', 10);

        return in_array($l, [10, 25, 50, 100], true) ? $l : 10;
    }
}
