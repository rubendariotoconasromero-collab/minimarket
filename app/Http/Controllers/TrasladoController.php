<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\Traslado;
use App\Support\FolioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TrasladoController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
        private readonly FolioService $folios,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();

        $historial = DB::table('traslados as t')
            ->join('sucursales as so', 'so.id', '=', 't.sucursal_origen_id')
            ->join('sucursales as sd', 'sd.id', '=', 't.sucursal_destino_id')
            ->join('usuarios as u', 'u.id', '=', 't.usuario_id')
            ->select('t.*', 'so.nombre as origen', 'sd.nombre as destino', 'u.nombre as usuario',
                DB::raw('(SELECT COUNT(*) FROM traslado_items ti WHERE ti.traslado_id = t.id) as n_items'),
                DB::raw('(SELECT COALESCE(SUM(ti.cantidad_enviada),0) FROM traslado_items ti WHERE ti.traslado_id = t.id) as cant_env'),
                DB::raw('(SELECT COALESCE(SUM(ti.cantidad_recibida),0) FROM traslado_items ti WHERE ti.traslado_id = t.id) as cant_rec'))
            ->where(fn ($w) => $w->where('t.sucursal_origen_id', $sucursalId)->orWhere('t.sucursal_destino_id', $sucursalId))
            ->orderByDesc('t.id')
            ->limit(100)
            ->get();

        return Inertia::render('Traslados/Index', [
            'tab' => $request->query('tab', 'nuevo'),
            'historial' => $historial,
            'destinos' => Sucursal::where('activa', true)->where('id', '<>', $sucursalId)->orderBy('nombre')->get(['id', 'nombre']),
            'sucursalActualId' => $sucursalId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'sucursal_destino_id' => ['required', 'exists:sucursales,id'],
            'items_json' => ['required', 'string'],
            'enviar_ahora' => ['nullable', 'boolean'],
            'auto_recibir' => ['nullable', 'boolean'],
            'comentarios' => ['nullable', 'string', 'max:500'],
        ]);

        $items = json_decode((string) $request->input('items_json'), true);
        if (! is_array($items) || ! $items) {
            throw ValidationException::withMessages(['items_json' => 'Agrega productos al traslado.']);
        }

        $origenId = $this->configuracion->sucursalActualId();
        $destinoId = (int) $request->input('sucursal_destino_id');
        if ($destinoId === $origenId) {
            throw ValidationException::withMessages(['sucursal_destino_id' => 'La sucursal de destino debe ser distinta al origen.']);
        }

        $enviarAhora = $request->boolean('enviar_ahora', true);
        $autoRecibir = $enviarAhora && $request->boolean('auto_recibir', false);

        DB::transaction(function () use ($items, $origenId, $destinoId, $enviarAhora, $autoRecibir, $request) {
            if ($enviarAhora) {
                $agregado = [];
                foreach ($items as $it) {
                    $agregado[(int) $it['producto_id']] = ($agregado[(int) $it['producto_id']] ?? 0) + (float) $it['cantidad'];
                }
                foreach ($agregado as $pid => $cant) {
                    $prod = Producto::find($pid);
                    if ($prod && ! $this->stock->hayStockSuficiente($prod, $origenId, $cant)) {
                        throw ValidationException::withMessages([
                            'items_json' => 'Stock insuficiente en origen para "' . $prod->descripcion . '".',
                        ]);
                    }
                }
            }

            $folio = $this->folios->siguiente('TR', 'traslados', $origenId, 'sucursal_origen_id');
            $estado = $autoRecibir ? 'recibido' : 'enviado';
            $traslado = Traslado::create([
                'folio' => $folio,
                'sucursal_origen_id' => $origenId,
                'sucursal_destino_id' => $destinoId,
                'estado' => $estado,
                'usuario_id' => $request->user()->id,
                'comentarios' => (string) $request->input('comentarios', ''),
                'enviar_ahora' => $enviarAhora,
                'auto_recibir' => $autoRecibir,
                'recibido_at' => $autoRecibir ? now() : null,
            ]);

            foreach ($items as $it) {
                $pid = (int) $it['producto_id'];
                $cant = (float) $it['cantidad'];
                if ($pid <= 0 || $cant <= 0) {
                    continue;
                }

                DB::table('traslado_items')->insert([
                    'traslado_id' => $traslado->id,
                    'producto_id' => $pid,
                    'cantidad_enviada' => $cant,
                    'cantidad_recibida' => $autoRecibir ? $cant : null,
                ]);

                if ($enviarAhora) {
                    $this->stock->mover($pid, $origenId, -$cant, 'traslado_salida', 'Traslado ' . $folio, 'TR-' . $traslado->id, $request->user()->id);
                    if ($autoRecibir) {
                        $this->replicarLotesEnDestino($traslado->id, $pid, $cant, $destinoId, 'TR-' . $traslado->id, $request->user()->id);
                    }
                }
            }
        });

        return redirect()->route('traslados.index', ['tab' => 'historial'])
            ->with('success', 'Traslado guardado.');
    }

    public function recibir(Request $request, int $id): RedirectResponse
    {
        $traslado = Traslado::findOrFail($id);
        if ($traslado->estado !== 'enviado') {
            return back()->with('error', 'El traslado no está pendiente de recepción.');
        }

        DB::transaction(function () use ($request, $traslado) {
            $items = DB::table('traslado_items')->where('traslado_id', $traslado->id)->get();
            foreach ($items as $it) {
                $recibida = max(0.0, (float) $request->input('rec_' . $it->id, $it->cantidad_enviada));
                DB::table('traslado_items')->where('id', $it->id)->update(['cantidad_recibida' => $recibida]);
                if ($recibida <= 0) {
                    continue;
                }

                if ((int) $traslado->enviar_ahora === 1) {
                    $this->replicarLotesEnDestino($traslado->id, (int) $it->producto_id, $recibida,
                        (int) $traslado->sucursal_destino_id, 'TR-' . $traslado->id, $request->user()->id, true);
                } else {
                    $prod = Producto::find($it->producto_id);
                    $fecha = $request->input('fecha_' . $it->id) ?: null;
                    if ($prod && $prod->usa_vencimiento && ! $fecha) {
                        throw ValidationException::withMessages([
                            'rec_' . $it->id => 'Indica la fecha del lote recibido para "' . $prod->descripcion . '".',
                        ]);
                    }
                    $this->stock->mover((int) $it->producto_id, (int) $traslado->sucursal_destino_id, $recibida,
                        'traslado_entrada', 'Recepción traslado ' . $traslado->folio, 'TR-' . $traslado->id, $request->user()->id, $fecha);
                }
            }
            $traslado->update(['estado' => 'recibido', 'recibido_at' => now()]);
        });

        return back()->with('success', 'Recepción confirmada.');
    }

    public function cancelar(int $id): RedirectResponse
    {
        $traslado = Traslado::findOrFail($id);

        DB::transaction(function () use ($traslado) {
            if ($traslado->estado === 'enviado' && (int) $traslado->enviar_ahora === 1) {
                $items = DB::table('traslado_items')->where('traslado_id', $traslado->id)->get();
                foreach ($items as $it) {
                    // Repone en origen recreando los lotes consumidos (Kardex de salida).
                    $this->replicarLotesEnDestino($traslado->id, (int) $it->producto_id, (float) $it->cantidad_enviada,
                        (int) $traslado->sucursal_origen_id, 'TR-' . $traslado->id, $traslado->usuario_id, false,
                        'traslado_salida', 'Cancelación traslado ' . $traslado->folio, 'traslado_entrada');
                }
            }
            $traslado->update(['estado' => 'cancelado']);
        });

        return back()->with('success', 'Traslado cancelado.');
    }

    /**
     * Repone/traslada cantidades recreando los lotes consumidos en la salida,
     * distribuyendo $cantidad sobre esos lotes en orden FEFO.
     * $desdeMovimiento = 'recibido' para recepción (solo hasta lo recibido por lote
     * no se puede saber: se toma en orden hasta cubrir $cantidad).
     */
    private function replicarLotesEnDestino(
        int $trasladoId,
        int $productoId,
        float $cantidad,
        int $destinoId,
        string $referencia,
        ?int $usuarioId,
        bool $esRecepcion = false,
        string $tipoOrigen = 'traslado_salida',
        string $motivo = '',
        string $tipoDestino = 'traslado_entrada',
    ): void {
        $referenciaBuscada = 'TR-' . $trasladoId;

        // Lotes consumidos al salir (Kardex negativo con fecha), en orden FEFO.
        $consumidos = DB::table('movimientos_kardex')
            ->where('referencia', $referenciaBuscada)
            ->where('tipo', $tipoOrigen)
            ->where('producto_id', $productoId)
            ->where('cantidad', '<', 0)
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get(['cantidad', 'fecha_vencimiento']);

        $motivoFinal = $motivo !== '' ? $motivo : ($esRecepcion
            ? 'Recepción traslado'
            : 'Traslado directo (auto-recibir)');

        if ($consumidos->isEmpty()) {
            // Sin lotes (producto sin vencimiento): entrada simple.
            $this->stock->mover($productoId, $destinoId, $cantidad, $tipoDestino, $motivoFinal, $referencia, $usuarioId);

            return;
        }

        $restante = $cantidad;
        foreach ($consumidos as $c) {
            if ($restante <= 0) {
                break;
            }
            $mover = min($restante, abs((float) $c->cantidad));
            if ($mover <= 0) {
                continue;
            }
            $this->stock->mover($productoId, $destinoId, $mover, $tipoDestino, $motivoFinal, $referencia, $usuarioId,
                $c->fecha_vencimiento ? (string) $c->fecha_vencimiento : null);
            $restante -= $mover;
        }
        if ($restante > 0.0001) {
            // Fallback (p.ej. recepción mayor a lo registrado): fecha del primer lote.
            $fecha = $consumidos->first()->fecha_vencimiento;
            $this->stock->mover($productoId, $destinoId, $restante, $tipoDestino, $motivoFinal, $referencia, $usuarioId,
                $fecha ? (string) $fecha : null);
        }
    }
}
