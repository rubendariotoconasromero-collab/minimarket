<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Ajuste;
use App\Models\AjusteItem;
use App\Models\Producto;
use App\Models\StockLote;
use App\Support\FolioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AjustesInventarioController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly StockService $stock,
        private readonly FolioService $folios,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();

        $historial = DB::table('ajustes as a')
            ->join('usuarios as u', 'u.id', '=', 'a.usuario_id')
            ->leftJoin('ajuste_items as ai', 'ai.ajuste_id', '=', 'a.id')
            ->select('a.*', 'u.nombre as usuario', DB::raw('COUNT(ai.id) as n_items'))
            ->where('a.sucursal_id', $sucursalId)
            ->groupBy('a.id', 'u.nombre')
            ->orderByDesc('a.id')
            ->limit(30)
            ->get();

        $detalle = [];
        if ($ajusteId = (int) $request->query('id', 0)) {
            $detalle = DB::table('ajuste_items as ai')
                ->join('productos as p', 'p.id', '=', 'ai.producto_id')
                ->select('ai.*', 'p.descripcion', 'p.codigo_barras')
                ->where('ai.ajuste_id', $ajusteId)
                ->get();
        }

        return Inertia::render('Ajustes/Index', [
            'tab' => $request->query('tab', 'conteo'),
            'historial' => $historial,
            'detalle' => $detalle,
            'ajusteVerId' => $ajusteId,
        ]);
    }

    public function conteo(Request $request): RedirectResponse
    {
        $request->validate([
            'items_json' => ['required', 'string'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $items = json_decode((string) $request->input('items_json'), true);
        if (! is_array($items) || ! $items) {
            throw ValidationException::withMessages(['items_json' => 'Agrega productos al conteo físico.']);
        }

        $sucursalId = $this->configuracion->sucursalActualId();
        $usuarioId = $request->user()->id;

        return DB::transaction(function () use ($items, $sucursalId, $usuarioId, $request) {
            $folio = $this->folios->siguiente('AJ', 'ajustes', $sucursalId);
            $ajuste = Ajuste::create([
                'folio' => $folio,
                'sucursal_id' => $sucursalId,
                'usuario_id' => $usuarioId,
                'tipo' => 'conteo_fisico',
                'motivo' => $request->input('motivo') ?: 'Conteo físico',
            ]);

            foreach ($items as $item) {
                $producto = Producto::find((int) ($item['producto_id'] ?? 0));
                if (! $producto) {
                    continue;
                }
                $nuevo = (float) ($item['stock_nuevo'] ?? 0);
                $loteId = isset($item['stock_lote_id']) && $item['stock_lote_id'] !== '' && $item['stock_lote_id'] !== null
                    ? (int) $item['stock_lote_id']
                    : null;

                if (! $producto->usa_vencimiento) {
                    $antes = $this->stock->stockActual($producto->id, $sucursalId);
                    $diff = $nuevo - $antes;
                    AjusteItem::create([
                        'ajuste_id' => $ajuste->id, 'producto_id' => $producto->id,
                        'stock_anterior' => $antes, 'stock_nuevo' => $nuevo, 'diferencia' => $diff,
                    ]);
                    if (abs($diff) > 0.0001) {
                        $this->stock->mover($producto->id, $sucursalId, $diff, 'ajuste', 'Conteo físico', $folio, $usuarioId);
                    }
                } elseif ($loteId) {
                    $lote = StockLote::where('id', $loteId)
                        ->where('producto_id', $producto->id)
                        ->where('sucursal_id', $sucursalId)
                        ->first();
                    if (! $lote) {
                        throw ValidationException::withMessages(['items_json' => 'Un lote indicado no pertenece al producto/sucursal.']);
                    }
                    $antes = (float) $lote->cantidad;
                    AjusteItem::create([
                        'ajuste_id' => $ajuste->id, 'producto_id' => $producto->id,
                        'stock_anterior' => $antes, 'stock_nuevo' => $nuevo, 'diferencia' => $nuevo - $antes,
                    ]);
                    $this->stock->fijarCantidadLote($lote->id, $nuevo, 'Conteo físico', $folio, $usuarioId);
                } else {
                    // Lote nuevo contado.
                    $fecha = $item['fecha_vencimiento'] ?? null;
                    if ($nuevo > 0 && ! $fecha) {
                        throw ValidationException::withMessages(['items_json' => 'Indica la fecha de vencimiento del lote nuevo contado.']);
                    }
                    AjusteItem::create([
                        'ajuste_id' => $ajuste->id, 'producto_id' => $producto->id,
                        'stock_anterior' => 0, 'stock_nuevo' => $nuevo, 'diferencia' => $nuevo,
                    ]);
                    if ($nuevo > 0) {
                        $this->stock->mover($producto->id, $sucursalId, $nuevo, 'ajuste', 'Conteo físico (lote nuevo)', $folio, $usuarioId, $fecha);
                    }
                }
            }

            return back()->with('success', "Conteo físico {$folio} guardado.");
        });
    }

    public function excel(Request $request): RedirectResponse
    {
        $request->validate([
            'archivo' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'fecha_vencimiento' => ['nullable', 'date'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $usuarioId = $request->user()->id;
        $fh = fopen($request->file('archivo')->getRealPath(), 'r');

        $filas = [];
        $primera = true;
        while (($row = fgetcsv($fh, 0, ',')) !== false) {
            if (count($row) < 2) {
                continue;
            }
            $cantTxt = trim((string) $row[1]);
            if ($primera && ! is_numeric(str_replace(',', '.', $cantTxt))) {
                $primera = false;
                continue;
            }
            $primera = false;
            $filas[] = [trim((string) $row[0]), (float) str_replace(',', '.', $cantTxt)];
        }
        fclose($fh);

        if (! $filas) {
            return back()->with('error', 'El archivo no tiene filas válidas (código,cantidad).');
        }

        $aplicados = 0;
        $omitidos = 0;
        $folio = 'AJ-?';

        DB::transaction(function () use ($filas, $sucursalId, $usuarioId, $request, &$aplicados, &$omitidos, &$folio) {
            $folio = $this->folios->siguiente('AJ', 'ajustes', $sucursalId);
            $ajuste = Ajuste::create([
                'folio' => $folio,
                'sucursal_id' => $sucursalId,
                'usuario_id' => $usuarioId,
                'tipo' => 'excel',
                'motivo' => 'Ajuste masivo por CSV',
            ]);

            foreach ($filas as [$codigo, $nuevo]) {
                $producto = Producto::where('codigo_barras', $codigo)->where('activo', true)->first();
                if (! $producto) {
                    $omitidos++;

                    continue;
                }

                $antes = $this->stock->stockActual($producto->id, $sucursalId);
                $diff = $nuevo - $antes;

                if ($diff > 0 && $producto->usa_vencimiento) {
                    $fecha = $request->input('fecha_vencimiento')
                        ?: $this->stock->proximoVencimiento($producto->id, $sucursalId);
                    if (! $fecha) {
                        $omitidos++;

                        continue;
                    }
                } else {
                    $fecha = null;
                }

                AjusteItem::create([
                    'ajuste_id' => $ajuste->id,
                    'producto_id' => $producto->id,
                    'stock_anterior' => $antes,
                    'stock_nuevo' => $nuevo,
                    'diferencia' => $diff,
                ]);

                if (abs($diff) > 0.0001) {
                    $this->stock->mover($producto->id, $sucursalId, $diff, 'ajuste', 'Ajuste por CSV', $folio, $usuarioId, $fecha);
                }
                $aplicados++;
            }
        });

        return back()->with('success', "Ajuste {$folio} procesado: {$aplicados} aplicado(s), {$omitidos} omitido(s).");
    }
}
