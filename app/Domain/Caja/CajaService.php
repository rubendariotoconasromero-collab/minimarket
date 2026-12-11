<?php

namespace App\Domain\Caja;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\CajaTurno;
use DomainException;
use Illuminate\Support\Facades\DB;

class CajaService
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function turnoAbierto(int $sucursalId, int $usuarioId): ?CajaTurno
    {
        return CajaTurno::query()
            ->where('sucursal_id', $sucursalId)
            ->where('usuario_id', $usuarioId)
            ->where('estado', 'abierta')
            ->orderByDesc('id')
            ->first();
    }

    public function abrir(int $sucursalId, int $usuarioId, ?float $fondo = null): CajaTurno
    {
        $existente = $this->turnoAbierto($sucursalId, $usuarioId);
        if ($existente) {
            return $existente;
        }

        $fondo ??= (float) ($this->configuracion->get('fondo_inicial_caja', '250', $sucursalId) ?: 250);

        return CajaTurno::create([
            'sucursal_id' => $sucursalId,
            'usuario_id' => $usuarioId,
            'estado' => 'abierta',
            'fondo_inicial' => $fondo,
        ]);
    }

    /**
     * Resumen del turno (espejo de la lógica validada en el sistema vanilla).
     */
    public function resumen(CajaTurno $turno): array
    {
        $desde = $turno->fecha_apertura;
        $hasta = $turno->fecha_cierre ?? now();

        $ventas = DB::table('ventas')
            ->where('caja_turno_id', $turno->id)
            ->where('estado', 'completada')
            ->get();

        $porMetodo = ['efectivo' => 0.0, 'qr' => 0.0, 'tarjeta' => 0.0, 'credito' => 0.0];
        $totalVentas = 0.0;
        foreach ($ventas as $v) {
            $totalVentas += (float) $v->total;
            $sumaPagos = (float) $v->pago_efectivo + (float) $v->pago_qr + (float) $v->pago_tarjeta + (float) $v->pago_credito;
            if ($sumaPagos <= 0) {
                $m = $v->metodo_pago === 'mixto' ? 'efectivo' : $v->metodo_pago;
                if (! isset($porMetodo[$m])) {
                    $m = 'efectivo';
                }
                $porMetodo[$m] += (float) $v->total;
            } else {
                foreach ($porMetodo as $k => $_) {
                    $porMetodo[$k] += (float) $v->{'pago_' . $k};
                }
            }
        }

        $gastos = (float) DB::table('gastos')
            ->where('sucursal_id', $turno->sucursal_id)
            ->where('afecta_caja', true)
            ->whereBetween('created_at', [$desde, $hasta])
            ->sum('monto');

        $abonos = DB::table('creditos_abonos')
            ->whereBetween('created_at', [$desde, $hasta])
            ->selectRaw("COALESCE(SUM(CASE WHEN metodo_pago IN ('efectivo','transferencia') THEN monto ELSE 0 END),0) as ef")
            ->selectRaw("COALESCE(SUM(CASE WHEN metodo_pago='qr' THEN monto ELSE 0 END),0) as qr")
            ->first();

        $devPorMetodo = ['efectivo' => 0.0, 'qr' => 0.0, 'tarjeta' => 0.0, 'credito' => 0.0];
        $totalDev = 0.0;
        $devs = DB::table('devoluciones as dv')
            ->join('ventas as v', 'v.id', '=', 'dv.venta_id')
            ->where('v.sucursal_id', $turno->sucursal_id)
            ->whereBetween('dv.created_at', [$desde, $hasta])
            ->groupBy('dv.metodo_pago')
            ->select('dv.metodo_pago', DB::raw('COALESCE(SUM(dv.monto),0) as t'))
            ->get();
        foreach ($devs as $d) {
            $m = $d->metodo_pago;
            if (! isset($devPorMetodo[$m])) {
                $m = 'efectivo';
            }
            $devPorMetodo[$m] += (float) $d->t;
            $totalDev += (float) $d->t;
        }

        $esperado = (float) $turno->fondo_inicial + $porMetodo['efectivo'] + (float) ($abonos->ef ?? 0) - $gastos - $devPorMetodo['efectivo'];

        return [
            'n_ventas' => $ventas->count(),
            'total_ventas_bruto' => round($totalVentas, 2),
            'por_metodo' => array_map(fn ($v) => round($v, 2), $porMetodo),
            'gastos' => round($gastos, 2),
            'abonos_efectivo' => (float) ($abonos->ef ?? 0),
            'abonos_qr' => (float) ($abonos->qr ?? 0),
            'devoluciones' => array_map(fn ($v) => round($v, 2), $devPorMetodo),
            'total_devoluciones' => round($totalDev, 2),
            'total_neto' => round($totalVentas - $totalDev, 2),
            'efectivo_esperado' => round($esperado, 2),
        ];
    }

    public function cerrar(CajaTurno $turno, float $efectivoReal): array
    {
        if ($turno->estado !== 'abierta') {
            throw new DomainException('Este turno ya fue cerrado.');
        }

        $resumen = $this->resumen($turno);
        $diferencia = round($efectivoReal - $resumen['efectivo_esperado'], 2);

        $turno->update([
            'estado' => 'cerrada',
            'fecha_cierre' => now(),
            'efectivo_esperado' => $resumen['efectivo_esperado'],
            'efectivo_real' => $efectivoReal,
            'diferencia' => $diferencia,
            'total_ventas' => $resumen['total_neto'],
        ]);

        return ['resumen' => $resumen, 'diferencia' => $diferencia];
    }
}
