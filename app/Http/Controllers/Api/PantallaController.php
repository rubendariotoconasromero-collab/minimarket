<?php

namespace App\Http\Controllers\Api;

use App\Domain\Configuracion\ConfiguracionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class PantallaController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function show(string $sessionId): JsonResponse
    {
        $row = DB::table('pantalla_sesiones')->where('session_id', $sessionId)->first();
        $data = $row ? json_decode((string) $row->payload, true) : null;
        if (! is_array($data)) {
            $data = ['items' => [], 'total' => 0, 'cliente' => '', 'estado' => 'esperando'];
        }

        return response()->json($data);
    }

    public function store(Request $request, string $sessionId): JsonResponse
    {
        $datos = $request->validate([
            'items' => ['nullable', 'array'],
            'total' => ['nullable', 'numeric', 'min:0'],
            'cliente' => ['nullable', 'string', 'max:180'],
            'estado' => ['nullable', 'string', 'max:30'],
        ]);

        $payload = json_encode([
            'items' => $datos['items'] ?? [],
            'total' => (float) ($datos['total'] ?? 0),
            'cliente' => (string) ($datos['cliente'] ?? ''),
            'estado' => (string) ($datos['estado'] ?? 'carrito'),
        ]);

        DB::table('pantalla_sesiones')->updateOrInsert(
            ['session_id' => $sessionId],
            [
                'sucursal_id' => $request->user() ? $this->configuracion->sucursalActualId() : null,
                'payload' => $payload,
            ]
        );

        return response()->json(['ok' => true]);
    }
}
