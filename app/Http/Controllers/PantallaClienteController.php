<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PantallaClienteController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function show(string $sessionId): Response
    {
        $row = DB::table('pantalla_sesiones')->where('session_id', $sessionId)->first();
        $sucursalId = $row?->sucursal_id ? (int) $row->sucursal_id : $this->configuracion->sucursalActualId();

        return Inertia::render('Pantalla/Show', [
            'sessionId' => $sessionId,
            'negocio' => $this->configuracion->get('nombre_negocio', 'Minimarket', $sucursalId),
            'media' => $this->configuracion->get('pantalla_cliente_media_h', '', $sucursalId),
        ]);
    }
}
