<?php

namespace App\Http\Controllers\Api;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\QrPago;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class QrController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function generar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'monto' => ['required', 'numeric', 'min:0'],
            'tipo' => ['nullable', 'in:dinamico,estatico'],
        ]);

        $sucursalId = $this->configuracion->sucursalActualId();
        $simulado = $this->boolConfig('qr_simulado', $sucursalId);
        $tipo = $datos['tipo'] ?? $this->configuracion->get('qr_tipo_preferido', 'dinamico', $sucursalId);
        if ($tipo !== 'estatico') {
            $tipo = 'dinamico';
        }

        $prefijo = $simulado ? 'SIM-' : ($tipo === 'estatico' ? 'QRS-' : 'QR-');
        $qrId = $prefijo . strtoupper(bin2hex(random_bytes(5)));

        QrPago::create([
            'qr_id' => $qrId,
            'sucursal_id' => $sucursalId,
            'monto' => $datos['monto'],
            'tipo' => $tipo,
            'estado' => 'pendiente',
        ]);

        return response()->json([
            'ok' => true,
            'qr_id' => $qrId,
            'monto' => (float) $datos['monto'],
            'tipo' => $tipo,
            'simulado' => $simulado,
            'payload' => 'MINIMARKET|' . $qrId . '|' . number_format((float) $datos['monto'], 2, '.', '') . '|' . $this->configuracion->get('qr_moneda', 'BOB', $sucursalId),
        ]);
    }

    public function verificar(string $qrId): JsonResponse
    {
        $qr = QrPago::where('qr_id', $qrId)->first();
        if (! $qr) {
            return response()->json(['error' => 'QR no encontrado'], 404);
        }

        if ($qr->estado === 'pendiente' && $qr->created_at && strtotime((string) $qr->created_at) < time() - 300) {
            $qr->update(['estado' => 'expirado']);
            $qr->refresh();
        }

        return response()->json([
            'qr_id' => $qr->qr_id,
            'estado' => $qr->estado,
            'monto' => (float) $qr->monto,
            'pagado' => $qr->estado === 'pagado',
        ]);
    }

    public function simular(Request $request): JsonResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        if (! $this->boolConfig('qr_simulado', $sucursalId)) {
            return response()->json(['error' => 'Modo simulado desactivado'], 403);
        }

        $datos = $request->validate(['qr_id' => ['required', 'string']]);
        $qr = QrPago::where('qr_id', $datos['qr_id'])->first();
        if (! $qr) {
            return response()->json(['error' => 'QR no encontrado'], 404);
        }

        $qr->update([
            'estado' => 'pagado',
            'referencia' => 'SIM-' . strtoupper(bin2hex(random_bytes(3))),
            'paid_at' => now(),
        ]);

        return response()->json(['ok' => true, 'qr_id' => $qr->qr_id, 'estado' => 'pagado', 'monto' => (float) $qr->monto]);
    }

    public function reclamar(Request $request): JsonResponse
    {
        $datos = $request->validate(['qr_id' => ['required', 'string']]);
        $qr = QrPago::where('qr_id', $datos['qr_id'])->where('estado', 'pagado')->first();

        return $qr
            ? response()->json(['ok' => true, 'qr_id' => $qr->qr_id, 'monto' => (float) $qr->monto])
            : response()->json(['ok' => false, 'error' => 'Pago no confirmado'], 404);
    }

    public function sincronizar(): JsonResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        QrPago::where('estado', 'pendiente')
            ->where('created_at', '<', now()->subMinutes(5))
            ->update(['estado' => 'expirado']);

        $row = QrPago::query()
            ->where('sucursal_id', $sucursalId)
            ->where('estado', 'pagado')
            ->whereDate('paid_at', today())
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(monto),0) as t')
            ->first();

        return response()->json([
            'ok' => true,
            'pagados_hoy' => (int) ($row->c ?? 0),
            'monto_hoy' => (float) ($row->t ?? 0),
        ]);
    }

    private function boolConfig(string $clave, int $sucursalId): bool
    {
        $v = $this->configuracion->get($clave, '0', $sucursalId);

        return $v === '1' || $v === 1 || $v === true;
    }
}
