<?php

namespace App\Domain\Ventas;

use App\Domain\Caja\CajaService;
use App\Domain\Configuracion\ConfiguracionService;
use App\Domain\Stock\StockService;
use App\Models\Cliente;
use App\Models\Devolucion;
use App\Models\MovimientoKardex;
use App\Models\Pesaje;
use App\Models\Producto;
use App\Models\QrPago;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaItem;
use App\Support\FolioService;
use DomainException;
use Illuminate\Support\Facades\DB;

class VentasService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly CajaService $caja,
        private readonly ConfiguracionService $configuracion,
        private readonly FolioService $folios,
    ) {}

    /**
     * Cobro completo (spec 03 §5). Espera el payload YA validado por el controlador.
     *
     * @return array{venta: Venta, caja_autoabierta: bool}
     */
    public function cobrar(array $data, User $cajero): array
    {
        $sucursalId = (int) ($data['sucursal_id'] ?? $this->configuracion->sucursalActualId());
        $conPesajes = (bool) array_column($data['items'], 'pesaje_codigo');
        $hash = $conPesajes ? $this->hashSolicitud($data) : null;

        return DB::transaction(function () use ($data, $cajero, $sucursalId, $hash) {
            // El lock de sucursal debe preceder a las lecturas del intento y del stock.
            $folio = $this->folios->siguiente('SC', 'ventas', $sucursalId);
            if (! empty($data['client_uuid'])) {
                $existente = Venta::where('client_uuid', $data['client_uuid'])->first();
                if ($existente) {
                    if ($existente->sucursal_id !== $sucursalId || $existente->cajero_id !== $cajero->id
                        || $existente->hash_solicitud !== $hash) {
                        throw new DomainException('Este identificador ya corresponde a otro cobro.');
                    }

                    return ['venta' => $existente, 'caja_autoabierta' => false, 'duplicada' => true];
                }
            }
            [$detalles, $subtotal] = $this->prepararDetalle($data['items'], $sucursalId, true);

            $turno = $this->caja->turnoAbierto($sucursalId, $cajero->id);
            $cajaAuto = false;
            if (! $turno) {
                $turno = $this->caja->abrir($sucursalId, $cajero->id);
                $cajaAuto = true;
            }

            $descuentoGlobal = max(0.0, (float) ($data['descuento_global'] ?? 0));
            $base = max(0.0, $subtotal - $descuentoGlobal);

            $ivaMonto = 0.0;
            if (! empty($data['agregar_iva'])) {
                $pct = (float) ($this->configuracion->get('iva_porcentaje', '13', $sucursalId) ?: 0);
                $ivaMonto = round($base * $pct / 100, 2);
            }
            $total = round($base + $ivaMonto, 2);

            // Cliente y puntos
            $cliente = null;
            if (! empty($data['cliente_id'])) {
                $cliente = Cliente::find((int) $data['cliente_id']);
            }

            $puntosUsados = 0;
            $descuentoPuntos = 0.0;
            if ($cliente && ! empty($data['usar_puntos']) && $this->boolConfig('habilitar_puntos', $sucursalId)) {
                $valorPunto = max(0.01, (float) ($this->configuracion->get('valor_punto', '1', $sucursalId) ?: 1));
                $maxUsar = (int) floor($total / $valorPunto);
                $puntosUsados = min((int) $cliente->puntos, $maxUsar, (int) ($data['puntos_a_usar'] ?? $maxUsar));
                if ($puntosUsados > 0) {
                    $descuentoPuntos = $this->configuracion->get('tipo_descuento_punto', 'monto', $sucursalId) === 'porcentaje'
                        ? round($total * ($puntosUsados / 100), 2)
                        : round($puntosUsados * $valorPunto, 2);
                    $descuentoPuntos = min($descuentoPuntos, $total);
                    $total = round($total - $descuentoPuntos, 2);
                    $descuentoGlobal += $descuentoPuntos;
                }
            }

            // Pagos por método
            $metodo = (string) ($data['metodo_pago'] ?? 'efectivo');
            $pagos = $data['pagos'] ?? [];
            $pagoEfectivo = $pagoQr = $pagoTarjeta = $pagoCredito = 0.0;
            $pagoRecibido = (float) ($data['pago_recibido'] ?? 0);
            $cambio = 0.0;

            switch ($metodo) {
                case 'efectivo':
                    if ($pagoRecibido < $total) {
                        throw new DomainException('El monto recibido es menor al total');
                    }
                    $cambio = round($pagoRecibido - $total, 2);
                    $pagoEfectivo = $total;
                    break;
                case 'qr':
                    $pagoQr = $total;
                    $pagoRecibido = $total;
                    break;
                case 'tarjeta':
                    $pagoTarjeta = $total;
                    $pagoRecibido = $total;
                    break;
                case 'credito':
                    if (! $cliente) {
                        throw new DomainException('Selecciona un cliente para vender a crédito');
                    }
                    $this->validarLimiteCredito($cliente, $total);
                    $pagoCredito = $total;
                    break;
                case 'mixto':
                    $pagoEfectivo = max(0.0, (float) ($pagos['efectivo'] ?? 0));
                    $pagoQr = max(0.0, (float) ($pagos['qr'] ?? 0));
                    $pagoTarjeta = max(0.0, (float) ($pagos['tarjeta'] ?? 0));
                    $pagoCredito = max(0.0, (float) ($pagos['credito'] ?? 0));
                    $suma = $pagoEfectivo + $pagoQr + $pagoTarjeta + $pagoCredito;
                    if (round($suma, 2) !== $total) {
                        throw new DomainException(sprintf('Los montos mixtos (Bs %.2f) no cubren el total (Bs %.2f)', $suma, $total));
                    }
                    if ($pagoCredito > 0) {
                        if (! $cliente) {
                            throw new DomainException('Selecciona un cliente para la parte a crédito');
                        }
                        $this->validarLimiteCredito($cliente, $pagoCredito);
                    }
                    if ($pagoRecibido > $pagoEfectivo) {
                        $cambio = round($pagoRecibido - $pagoEfectivo, 2);
                    }
                    break;
                default:
                    throw new DomainException('Método de pago no válido.');
            }

            // Confirmación QR
            $qrId = (string) ($data['qr_id'] ?? '');
            if ($pagoQr > 0) {
                $simulado = $this->boolConfig('qr_simulado', $sucursalId);
                if ($qrId === '' || (! $simulado && str_starts_with($qrId, 'SIM-'))) {
                    throw new DomainException('Falta la confirmación del pago QR');
                }
                $qr = QrPago::where('qr_id', $qrId)->lockForUpdate()->first();
                if ((! $simulado || $hash || $qr) && $qr?->estado !== 'pagado') {
                    throw new DomainException('El pago QR aún no fue confirmado.');
                }
                if (($qr && $qr->sucursal_id !== $sucursalId)
                    || ($hash && ((float) $qr->monto !== $pagoQr || $qr->tipo !== 'dinamico'))) {
                    throw new DomainException('El QR no corresponde a la sucursal, tipo o monto del cobro.');
                }
                if ($qr?->tipo === 'dinamico' && Venta::where('qr_id', $qrId)->where('pago_qr', '>', 0)->exists()) {
                    throw new DomainException('Este pago QR ya está vinculado a otra venta.');
                }
            }

            // Puntos ganados
            $puntosGanados = 0;
            if ($cliente && $this->boolConfig('habilitar_puntos', $sucursalId) && $total > 0) {
                $porMonto = max(1.0, (float) ($this->configuracion->get('puntos_por_monto', '100', $sucursalId) ?: 100));
                $puntosGanados = (int) floor($total / $porMonto)
                    * max(0, (int) ($this->configuracion->get('puntos_otorgados', '1', $sucursalId) ?: 1));
            }

            $cotizacionId = ! empty($data['cotizacion_id']) ? (int) $data['cotizacion_id'] : null;

            $venta = Venta::create([
                'folio' => $folio,
                'client_uuid' => $data['client_uuid'] ?? null,
                'hash_solicitud' => $hash,
                'sucursal_id' => $sucursalId,
                'cajero_id' => $cajero->id,
                'cliente_id' => $cliente?->id,
                'metodo_pago' => $metodo,
                'subtotal' => $subtotal,
                'descuento' => $descuentoGlobal,
                'iva_monto' => $ivaMonto,
                'total' => $total,
                'pago_recibido' => $pagoRecibido,
                'cambio' => $cambio,
                'pago_efectivo' => $pagoEfectivo,
                'pago_qr' => $pagoQr,
                'pago_tarjeta' => $pagoTarjeta,
                'pago_credito' => $pagoCredito,
                'nota' => substr((string) ($data['nota'] ?? ''), 0, 255),
                'caja_turno_id' => $turno->id,
                'cotizacion_id' => $cotizacionId,
                'puntos_usados' => $puntosUsados,
                'puntos_ganados' => $puntosGanados,
                'qr_id' => $qrId,
                'estado' => 'completada',
            ]);

            foreach ($detalles as $d) {
                $prod = $d['producto'];
                $linea = VentaItem::create([
                    'venta_id' => $venta->id,
                    'producto_id' => $prod->id,
                    'descripcion' => $d['pesaje']?->descripcion ?? $prod->descripcion,
                    'codigo' => $d['pesaje']?->codigo ?? $prod->codigo_barras ?? '',
                    'cantidad' => $d['cantidad'],
                    'precio_unitario' => $d['precio'],
                    'costo_unitario' => (float) $prod->precio_costo,
                    'descuento' => $d['descuento'],
                    'importe' => $d['importe'],
                    'tipo_venta' => $prod->tipo_venta,
                    'precio_extra_nombre' => $d['extra'],
                ]);
                $this->stock->descontarParaVenta($prod, $sucursalId, $d['cantidad'], 'VENTA-' . $venta->id, $cajero->id);
                $d['pesaje']?->update(['estado' => 'cobrado', 'venta_item_id' => $linea->id]);
            }

            if ($cotizacionId) {
                DB::table('cotizaciones')
                    ->where('id', $cotizacionId)
                    ->where('estado', 'pendiente')
                    ->update(['estado' => 'vendida', 'venta_id' => $venta->id]);
            }

            if ($cliente) {
                $cliente->update([
                    'saldo_actual' => (float) $cliente->saldo_actual + $pagoCredito,
                    'puntos' => max(0, (int) $cliente->puntos - $puntosUsados + $puntosGanados),
                ]);
            }

            if (! empty($data['session_id'])) {
                DB::table('pantalla_sesiones')->updateOrInsert(
                    ['session_id' => (string) $data['session_id']],
                    [
                        'sucursal_id' => $sucursalId,
                        'payload' => json_encode(['items' => [], 'total' => 0, 'cliente' => '', 'estado' => 'pagado']),
                    ]
                );
            }

            return ['venta' => $venta->fresh(), 'caja_autoabierta' => $cajaAuto];
        }, 3);
    }

    private function hashSolicitud(array $datos): string
    {
        unset($datos['client_uuid'], $datos['session_id']);
        $ordenar = function (array $valores) use (&$ordenar): array {
            ksort($valores);
            foreach ($valores as $clave => $valor) {
                if (is_array($valor)) {
                    $valores[$clave] = $ordenar($valor);
                }
            }

            return $valores;
        };

        return hash('sha256', json_encode($ordenar($datos), JSON_THROW_ON_ERROR));
    }

    public function validarPesajes(array $items, int $sucursalId): float
    {
        return $this->prepararDetalle($items, $sucursalId, false)[1];
    }

    private function prepararDetalle(array $items, int $sucursalId, bool $bloquear): array
    {
        $codigos = array_column($items, 'pesaje_codigo');
        sort($codigos, SORT_STRING);
        $bolsas = $pesados = [];
        foreach ($codigos as $codigo) {
            if (isset($bolsas[$codigo])) {
                throw new DomainException("Etiqueta repetida: $codigo.");
            }
            $consulta = Pesaje::where('codigo', $codigo)->where('sucursal_id', $sucursalId);
            $bolsa = ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
            if (! $bolsa || $bolsa->estado !== 'pendiente' || $bolsa->venta_item_id !== null) {
                throw new DomainException("Etiqueta $codigo inexistente, anulada o ya cobrada en esta sucursal.");
            }
            $bolsas[$codigo] = $bolsa;
            $pesados[$bolsa->producto_id] = true;
        }

        // Detalle y subtotal
        $detalles = [];
        $subtotal = 0.0;
        foreach ($items as $it) {
            $producto = Producto::find((int) $it['producto_id']);
            if (! $producto) {
                throw new DomainException('Producto no encontrado: ' . $it['producto_id']);
            }
            $pesaje = $bolsas[$it['pesaje_codigo'] ?? ''] ?? null;
            if ($pesaje) {
                if ($producto->id !== $pesaje->producto_id || ! $producto->activo || $producto->tipo_venta !== 'granel'
                    || ! DB::table('producto_sucursal')->where('sucursal_id', $sucursalId)->where('producto_id', $producto->id)->exists()) {
                    throw new DomainException("Producto no disponible o incorrecto para la etiqueta $pesaje->codigo.");
                }
                $cantidad = (float) ($pesaje->gramos / 1000);
                $precio = (float) $pesaje->precio_kg;
                $importe = (float) $pesaje->importe;
                if ((float) $it['cantidad'] !== $cantidad || (float) $it['precio'] !== $precio
                    || (float) ($it['descuento'] ?? 0) !== 0.0 || ($it['precio_extra_nombre'] ?? '') !== ''
                    || (int) ($it['gramos'] ?? $pesaje->gramos) !== $pesaje->gramos
                    || (float) ($it['importe'] ?? $importe) !== $importe) {
                    throw new DomainException("Los datos de la etiqueta $pesaje->codigo cambiaron. Vuelve a escanearla.");
                }
                $descItem = 0.0;
            } else {
                $cantidad = (float) $it['cantidad'];
                $precio = (float) $it['precio'];
                $descItem = max(0.0, (float) ($it['descuento'] ?? 0));
                $importe = round($precio * $cantidad - $descItem, 2);
            }
            $subtotal += $importe;
            $detalles[] = [
                'producto' => $producto,
                'pesaje' => $pesaje,
                'cantidad' => $cantidad,
                'precio' => $precio,
                'descuento' => $descItem,
                'importe' => $importe,
                'extra' => (string) ($it['precio_extra_nombre'] ?? ''),
            ];
        }
        if (! $detalles) {
            throw new DomainException('La venta no tiene productos.');
        }

        // Control de stock previo (agregado por producto)
        $permitirSinStock = $this->boolConfig('permitir_venta_sin_stock', $sucursalId);
        if (! $permitirSinStock || $bolsas) {
            $agregado = [];
            foreach ($detalles as $d) {
                if ($permitirSinStock && ! isset($pesados[$d['producto']->id])) {
                    continue;
                }
                $agregado[$d['producto']->id] = ($agregado[$d['producto']->id] ?? 0.0) + $d['cantidad'];
            }
            foreach ($agregado as $pid => $cant) {
                $prod = Producto::findOrFail($pid);
                if (! $this->stock->hayStockSuficiente($prod, $sucursalId, $cant)) {
                    $disp = $this->stock->stockActual($pid, $sucursalId);
                    throw new DomainException(sprintf('Stock insuficiente de "%s" (disp. %s)', $prod->descripcion, $disp));
                }
            }
        }

        return [$detalles, round($subtotal, 2)];
    }

    /**
     * Devolución parcial por ítem. Devuelve el monto devuelto.
     */
    public function devolver(Venta $venta, int $ventaItemId, float $cantidad, string $motivo, User $actor, ?string $metodoPago = null): float
    {
        return DB::transaction(function () use ($venta, $ventaItemId, $cantidad, $motivo, $actor, $metodoPago) {
            $venta = Venta::lockForUpdate()->findOrFail($venta->id);
            if ($venta->estado !== 'completada') {
                throw new DomainException('La venta no está activa.');
            }

            $item = VentaItem::where('venta_id', $venta->id)->whereKey($ventaItemId)->first();
            if (! $item) {
                throw new DomainException('Ítem no encontrado en la venta.');
            }

            $yaDevuelto = (float) (Devolucion::where('venta_item_id', $item->id)->sum('cantidad') ?? 0);
            if ($cantidad <= 0 || $yaDevuelto + $cantidad > (float) $item->cantidad + 0.0001) {
                throw new DomainException('Cantidad a devolver inválida.');
            }

            $monto = round(((float) $item->importe) * ($cantidad / (float) $item->cantidad), 2);
            $metodo = $metodoPago ?? ($venta->metodo_pago === 'mixto' ? 'efectivo' : $venta->metodo_pago);

            Devolucion::create([
                'venta_id' => $venta->id,
                'venta_item_id' => $item->id,
                'producto_id' => $item->producto_id,
                'cantidad' => $cantidad,
                'monto' => $monto,
                'metodo_pago' => $metodo,
                'motivo' => substr($motivo, 0, 180),
                'usuario_id' => $actor->id,
            ]);

            if ($item->producto_id) {
                $prod = Producto::find($item->producto_id);
                if ($prod) {
                    $fecha = $this->fechaLoteDeVenta($venta->id, (int) $item->producto_id);
                    $this->stock->reponerParaVenta($prod, (int) $venta->sucursal_id, $cantidad, 'VENTA-' . $venta->id, $actor->id, $fecha);
                }
            }

            // Reversión proporcional del saldo a crédito (BR-06)
            if ($venta->cliente_id && (float) $venta->pago_credito > 0 && (float) $venta->total > 0) {
                $cliente = Cliente::find($venta->cliente_id);
                if ($cliente) {
                    $reduccion = round($monto * (float) $venta->pago_credito / (float) $venta->total, 2);
                    $cliente->update([
                        'saldo_actual' => max(0.0, (float) $cliente->saldo_actual - $reduccion),
                    ]);
                }
            }

            return $monto;
        });
    }

    /**
     * Cancelación completa: Admin o PIN administrativo. Revierte stock, saldo y puntos.
     */
    public function cancelar(Venta $venta, ?string $pin, User $actor): void
    {
        if ($venta->estado !== 'completada') {
            throw new DomainException('La venta ya no está activa.');
        }

        $pinOk = $pin !== null && $pin !== ''
            && hash_equals((string) $this->configuracion->get('pin_administrativo', '', $venta->sucursal_id), $pin);

        if (! $actor->esAdmin() && ! $pinOk) {
            throw new DomainException('Se requiere el PIN administrativo.');
        }

        DB::transaction(function () use ($venta, $actor) {
            $venta = Venta::lockForUpdate()->findOrFail($venta->id);
            if ($venta->estado !== 'completada') {
                throw new DomainException('La venta ya no está activa.');
            }
            $items = VentaItem::where('venta_id', $venta->id)->get();
            $devueltoTotal = (float) (Devolucion::where('venta_id', $venta->id)->sum('monto') ?? 0);

            foreach ($items as $item) {
                if (! $item->producto_id) {
                    continue;
                }
                $devuelta = (float) (Devolucion::where('venta_item_id', $item->id)->sum('cantidad') ?? 0);
                $restante = (float) $item->cantidad - $devuelta;
                if ($restante <= 0) {
                    continue;
                }
                $prod = Producto::find($item->producto_id);
                if ($prod) {
                    $fecha = $this->fechaLoteDeVenta($venta->id, (int) $item->producto_id);
                    $this->stock->reponerParaVenta($prod, (int) $venta->sucursal_id, $restante, 'VENTA-' . $venta->id, $actor->id, $fecha);
                }
            }

            $venta->update(['estado' => 'cancelada']);

            if ($venta->cliente_id) {
                $cliente = Cliente::find($venta->cliente_id);
                if ($cliente) {
                    $totalVenta = max(0.01, (float) $venta->total);
                    $creditoRestante = round((float) $venta->pago_credito * max(0.0, $totalVenta - $devueltoTotal) / $totalVenta, 2);
                    $cliente->update([
                        'saldo_actual' => max(0.0, (float) $cliente->saldo_actual - $creditoRestante),
                        'puntos' => max(0, (int) $cliente->puntos - (int) $venta->puntos_ganados + (int) $venta->puntos_usados),
                    ]);
                }
            }
        });
    }

    private function validarLimiteCredito(Cliente $cliente, float $monto): void
    {
        $limite = (float) $cliente->limite_credito;
        if ($limite > 0 && (float) $cliente->saldo_actual + $monto > $limite) {
            throw new DomainException('El cliente supera su límite de crédito');
        }
    }

    private function boolConfig(string $clave, int $sucursalId): bool
    {
        $v = $this->configuracion->get($clave, '0', $sucursalId);

        return $v === '1' || $v === 1 || $v === true;
    }

    private function fechaLoteDeVenta(int $ventaId, int $productoId): ?string
    {
        $fecha = MovimientoKardex::query()
            ->where('producto_id', $productoId)
            ->where('referencia', 'VENTA-' . $ventaId)
            ->where('tipo', 'venta')
            ->whereNotNull('fecha_vencimiento')
            ->orderByDesc('id')
            ->value('fecha_vencimiento');

        return $fecha ? (string) $fecha : null;
    }
}
