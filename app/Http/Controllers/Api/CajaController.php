<?php

namespace App\Http\Controllers\Api;

use App\Domain\Caja\CajaService;
use App\Domain\Configuracion\ConfiguracionService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CajaController extends Controller
{
    public function __construct(
        private readonly CajaService $caja,
        private readonly ConfiguracionService $configuracion,
    ) {}

    public function resumen(Request $request): JsonResponse
    {
        $turno = $this->caja->turnoAbierto($this->configuracion->sucursalActualId(), $request->user()->id);

        return response()->json([
            'turno' => $turno,
            'resumen' => $turno ? $this->caja->resumen($turno) : null,
        ]);
    }

    public function abrir(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'fondo_inicial' => ['nullable', 'numeric', 'min:0'],
        ]);

        $turno = $this->caja->abrir(
            $this->configuracion->sucursalActualId(),
            $request->user()->id,
            isset($datos['fondo_inicial']) ? (float) $datos['fondo_inicial'] : null,
        );

        return response()->json(['ok' => true, 'turno' => $turno]);
    }

    public function cerrar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'efectivo_real' => ['required', 'numeric', 'min:0'],
        ]);

        $turno = $this->caja->turnoAbierto($this->configuracion->sucursalActualId(), $request->user()->id);
        if (! $turno) {
            return response()->json(['error' => 'No hay caja abierta'], 409);
        }

        try {
            $resultado = $this->caja->cerrar($turno, (float) $datos['efectivo_real']);
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'turno_id' => $turno->id,
            'diferencia' => $resultado['diferencia'],
            'resumen' => $resultado['resumen'],
        ]);
    }
}
