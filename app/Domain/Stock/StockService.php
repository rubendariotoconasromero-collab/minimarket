<?php

namespace App\Domain\Stock;

use App\Exceptions\StockInsuficienteException;
use App\Models\MovimientoKardex;
use App\Models\Producto;
use App\Models\ProductoSucursal;
use App\Models\StockLote;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único punto de cambio de stock (ADR-003, BR-01/02/11).
 * - Productos con vencimiento: el stock vive en `stock_lotes` (FEFO al salir).
 * - Productos sin vencimiento: el stock vive en `producto_sucursal.stock`.
 * - Paquetes: al vender se expanden en sus componentes.
 * Todo movimiento genera su(s) fila(s) de Kardex en la misma transacción.
 */
class StockService
{
    public function asegurarProductoSucursal(int $productoId, int $sucursalId): ProductoSucursal
    {
        return ProductoSucursal::firstOrCreate([
            'producto_id' => $productoId,
            'sucursal_id' => $sucursalId,
        ]);
    }

    public function stockActual(int $productoId, int $sucursalId): float
    {
        $ps = ProductoSucursal::query()
            ->where('producto_id', $productoId)
            ->where('sucursal_id', $sucursalId)
            ->first();

        return $ps ? (float) $ps->stock : 0.0;
    }

    public function proximoVencimiento(int $productoId, int $sucursalId): ?string
    {
        $fecha = StockLote::query()
            ->where('producto_id', $productoId)
            ->where('sucursal_id', $sucursalId)
            ->where('cantidad', '>', 0)
            ->min('fecha_vencimiento');

        return $fecha ? (string) $fecha : null;
    }

    /**
     * Mueve stock y registra Kardex. Devuelve el nuevo stock total.
     * $delta > 0 entrada (en productos con vencimiento exige $fechaVencimiento);
     * $delta < 0 salida FEFO por lote.
     */
    public function mover(
        int $productoId,
        int $sucursalId,
        float $delta,
        string $tipo,
        string $motivo = '',
        string $referencia = '',
        ?int $usuarioId = null,
        ?string $fechaVencimiento = null,
        bool $permitirNegativo = false,
    ): float {
        return DB::transaction(function () use ($productoId, $sucursalId, $delta, $tipo, $motivo, $referencia, $usuarioId, $fechaVencimiento, $permitirNegativo) {
            $producto = Producto::findOrFail($productoId);
            $this->asegurarProductoSucursal($productoId, $sucursalId);
            $ps = ProductoSucursal::query()
                ->where('producto_id', $productoId)
                ->where('sucursal_id', $sucursalId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $producto->usa_inventario || $delta == 0.0) {
                return (float) $ps->stock;
            }

            $antes = (float) $ps->stock;
            /** @var list<array{cantidad: float, lote_id: ?int, fecha: ?string}> $movimientos */
            $movimientos = [];

            if ($delta > 0) {
                if ($producto->usa_vencimiento) {
                    if (! $fechaVencimiento) {
                        throw new InvalidArgumentException(
                            'Para registrar una entrada de un producto con vencimiento se requiere la fecha del lote.'
                        );
                    }
                    $lote = StockLote::firstOrCreate(
                        [
                            'producto_id' => $productoId,
                            'sucursal_id' => $sucursalId,
                            'fecha_vencimiento' => $fechaVencimiento,
                        ],
                        ['cantidad' => 0]
                    );
                    $lote = StockLote::whereKey($lote->id)->lockForUpdate()->firstOrFail();
                    $lote->cantidad = (float) $lote->cantidad + $delta;
                    $lote->save();
                    $movimientos[] = ['cantidad' => $delta, 'lote_id' => (int) $lote->id, 'fecha' => $fechaVencimiento];
                } else {
                    $movimientos[] = ['cantidad' => $delta, 'lote_id' => null, 'fecha' => null];
                }
            } else {
                $necesario = -$delta;
                if ($producto->usa_vencimiento) {
                    $lotes = StockLote::query()
                        ->where('producto_id', $productoId)
                        ->where('sucursal_id', $sucursalId)
                        ->where('cantidad', '>', 0)
                        ->orderBy('fecha_vencimiento')
                        ->lockForUpdate()
                        ->get();

                    $disponible = (float) $lotes->sum(fn ($l) => (float) $l->cantidad);
                    if ($disponible < $necesario && ! $permitirNegativo) {
                        throw new StockInsuficienteException($productoId, $disponible, $necesario, (string) $producto->descripcion);
                    }

                    $restante = $necesario;
                    foreach ($lotes as $lote) {
                        if ($restante <= 0) {
                            break;
                        }
                        $consume = min((float) $lote->cantidad, $restante);
                        if ($consume <= 0) {
                            continue;
                        }
                        $lote->cantidad = (float) $lote->cantidad - $consume;
                        $lote->save();
                        $movimientos[] = ['cantidad' => -$consume, 'lote_id' => (int) $lote->id, 'fecha' => (string) $lote->fecha_vencimiento];
                        $restante -= $consume;
                    }
                    if ($restante > 0.0001) {
                        // Solo si permitirNegativo: el faltante no tiene lote.
                        $movimientos[] = ['cantidad' => -$restante, 'lote_id' => null, 'fecha' => null];
                    }
                } else {
                    if (! $permitirNegativo && $antes < $necesario) {
                        throw new StockInsuficienteException($productoId, $antes, $necesario, (string) $producto->descripcion);
                    }
                    $movimientos[] = ['cantidad' => $delta, 'lote_id' => null, 'fecha' => null];
                }
            }

            $despues = $antes + $delta;
            $ps->stock = $despues;
            if ($producto->usa_vencimiento) {
                $ps->fecha_vencimiento = $this->proximoVencimiento($productoId, $sucursalId);
            }
            $ps->save();

            $saldo = $antes;
            foreach ($movimientos as $mov) {
                $nuevoSaldo = $saldo + $mov['cantidad'];
                MovimientoKardex::create([
                    'producto_id' => $productoId,
                    'sucursal_id' => $sucursalId,
                    'stock_lote_id' => $mov['lote_id'],
                    'tipo' => $tipo,
                    'cantidad' => $mov['cantidad'],
                    'stock_anterior' => $saldo,
                    'stock_nuevo' => $nuevoSaldo,
                    'motivo' => $motivo,
                    'referencia' => $referencia,
                    'usuario_id' => $usuarioId,
                    'fecha_vencimiento' => $mov['fecha'],
                ]);
                $saldo = $nuevoSaldo;
            }

            return $despues;
        });
    }

    /**
     * Fija la cantidad de un lote puntual (conteo físico por lote).
     * Registra Kardex por la diferencia contra ese lote específico.
     */
    public function fijarCantidadLote(int $loteId, float $nuevoStock, string $motivo = 'Conteo fisico', string $referencia = '', ?int $usuarioId = null): float
    {
        return DB::transaction(function () use ($loteId, $nuevoStock, $motivo, $referencia, $usuarioId) {
            $lote = StockLote::whereKey($loteId)->lockForUpdate()->firstOrFail();
            $antesLote = (float) $lote->cantidad;
            $diff = $nuevoStock - $antesLote;
            if (abs($diff) < 0.0001) {
                return $antesLote;
            }

            $ps = ProductoSucursal::query()
                ->where('producto_id', $lote->producto_id)
                ->where('sucursal_id', $lote->sucursal_id)
                ->lockForUpdate()
                ->firstOrFail();

            $antesTotal = (float) $ps->stock;
            $lote->cantidad = $nuevoStock;
            $lote->save();

            $ps->stock = $antesTotal + $diff;
            $ps->fecha_vencimiento = $this->proximoVencimiento((int) $lote->producto_id, (int) $lote->sucursal_id);
            $ps->save();

            MovimientoKardex::create([
                'producto_id' => $lote->producto_id,
                'sucursal_id' => $lote->sucursal_id,
                'stock_lote_id' => $lote->id,
                'tipo' => 'ajuste',
                'cantidad' => $diff,
                'stock_anterior' => $antesTotal,
                'stock_nuevo' => $antesTotal + $diff,
                'motivo' => $motivo,
                'referencia' => $referencia,
                'usuario_id' => $usuarioId,
                'fecha_vencimiento' => $lote->fecha_vencimiento,
            ]);

            return $nuevoStock;
        });
    }

    /**
     * ¿Hay stock suficiente para vender $cantidad (expandiendo paquetes)?
     */
    public function hayStockSuficiente(Producto $producto, int $sucursalId, float $cantidad): bool
    {
        $necesidades = [];
        $this->acumularNecesidades($producto, $cantidad, $sucursalId, $necesidades, 0);

        foreach ($necesidades as $productoId => $cant) {
            if ($this->stockActual((int) $productoId, $sucursalId) < $cant - 0.0001) {
                return false;
            }
        }

        return true;
    }

    /**
     * Unidades completas disponibles para vender. En paquetes se calcula
     * según el stock de sus componentes, sin escribirlo en producto_sucursal.
     */
    public function disponibleParaVenta(Producto $producto, int $sucursalId): float
    {
        if (! $producto->usa_inventario || $producto->tipo_venta !== 'paquete' || ! $producto->componentes()->exists()) {
            return $this->stockActual((int) $producto->id, $sucursalId);
        }

        $necesidades = [];
        $this->acumularNecesidades($producto, 1, $sucursalId, $necesidades, 0);

        $disponibles = [];
        foreach ($necesidades as $productoId => $cantidad) {
            if ($cantidad <= 0) {
                continue;
            }
            $disponibles[] = floor(($this->stockActual((int) $productoId, $sucursalId) + 0.0001) / $cantidad);
        }

        if ($disponibles === []) {
            return $this->stockActual((int) $producto->id, $sucursalId);
        }

        return max(0.0, (float) min($disponibles));
    }

    /**
     * Descuenta el stock de una venta (FEFO si vence; componentes si es paquete).
     */
    public function descontarParaVenta(Producto $producto, int $sucursalId, float $cantidad, string $referencia, ?int $usuarioId = null): void
    {
        if (! $producto->usa_inventario) {
            return;
        }

        if ($producto->tipo_venta === 'paquete') {
            $componentes = $producto->componentes()->get();
            if ($componentes->isNotEmpty()) {
                foreach ($componentes as $comp) {
                    $componente = Producto::findOrFail($comp->componente_id);
                    $this->descontarParaVenta($componente, $sucursalId, (float) $comp->cantidad * $cantidad, $referencia, $usuarioId);
                }

                return;
            }
        }

        $this->mover((int) $producto->id, $sucursalId, -$cantidad, 'venta', 'Venta', $referencia, $usuarioId);
    }

    /**
     * Repone stock de una devolución/cancelación. Para productos con
     * vencimiento debe indicarse la fecha del lote a reponer.
     */
    public function reponerParaVenta(Producto $producto, int $sucursalId, float $cantidad, string $referencia, ?int $usuarioId = null, ?string $fechaVencimiento = null): void
    {
        if (! $producto->usa_inventario) {
            return;
        }

        if ($producto->tipo_venta === 'paquete') {
            $componentes = $producto->componentes()->get();
            if ($componentes->isNotEmpty()) {
                foreach ($componentes as $comp) {
                    $componente = Producto::findOrFail($comp->componente_id);
                    $this->reponerParaVenta($componente, $sucursalId, (float) $comp->cantidad * $cantidad, $referencia, $usuarioId, $fechaVencimiento);
                }

                return;
            }
        }

        $this->mover((int) $producto->id, $sucursalId, $cantidad, 'devolucion', 'Devolución', $referencia, $usuarioId, $fechaVencimiento);
    }

    /**
     * @param  array<int, float>  $necesidades
     */
    private function acumularNecesidades(Producto $producto, float $cantidad, int $sucursalId, array &$necesidades, int $profundidad): void
    {
        if ($profundidad > 5) {
            throw new InvalidArgumentException('Estructura de paquetes demasiado profunda o circular.');
        }
        if (! $producto->usa_inventario) {
            return;
        }

        if ($producto->tipo_venta === 'paquete') {
            $componentes = $producto->componentes()->get();
            if ($componentes->isNotEmpty()) {
                foreach ($componentes as $comp) {
                    $componente = Producto::findOrFail($comp->componente_id);
                    $this->acumularNecesidades($componente, (float) $comp->cantidad * $cantidad, $sucursalId, $necesidades, $profundidad + 1);
                }

                return;
            }
        }

        $id = (int) $producto->id;
        $necesidades[$id] = ($necesidades[$id] ?? 0.0) + $cantidad;
    }
}
