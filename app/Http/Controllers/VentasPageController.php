<?php

namespace App\Http\Controllers;

use App\Domain\Caja\CajaService;
use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Departamento;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VentasPageController extends Controller
{
    public function __construct(
        private readonly ConfiguracionService $configuracion,
        private readonly CajaService $caja,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Ventas/Index', $this->props($request));
    }

    public function pos(Request $request): Response
    {
        return Inertia::render('Pos/Index', $this->props($request));
    }

    private function props(Request $request): array
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $cfg = fn (string $k, $def = null) => $this->configuracion->get($k, $def, $sucursalId);
        $bool = fn ($v) => $v === '1' || $v === 1 || $v === true;

        $turno = $this->caja->turnoAbierto($sucursalId, $request->user()->id);

        return [
            'posConfig' => [
                'sucursal_id' => $sucursalId,
                'cajero_id' => $request->user()->id,
                'permitir_sin_stock' => $bool($cfg('permitir_venta_sin_stock', '0')),
                'iva_porcentaje' => (float) ($cfg('iva_porcentaje', '13') ?: 0),
                'puntos_habilitado' => $bool($cfg('habilitar_puntos', '1')),
                'puntos_valor' => (float) ($cfg('valor_punto', '1') ?: 1),
                'puntos_tipo' => (string) $cfg('tipo_descuento_punto', 'monto'),
                'qr_habilitado' => $bool($cfg('qr_habilitado', '1')),
                'qr_simulado' => $bool($cfg('qr_simulado', '0')),
                'qr_voz' => $bool($cfg('qr_voz_alerta', '1')),
                'qr_tipo' => (string) ($cfg('qr_tipo_preferido', 'dinamico') ?: 'dinamico'),
                'qr_estatico_payload' => (string) ($cfg('qr_estatico_payload', '') ?: ''),
                'qr_estatico_id' => (string) ($cfg('qr_estatico_id', '') ?: ''),
                'bascula_habilitada' => $bool($cfg('bascula_habilitada', '0')),
                'bascula_ip' => $cfg('bascula_ip'),
                'bascula_prefijo' => (string) ($cfg('bascula_etiquetas_prefijo', '20') ?: '20'),
                'bascula_tipo' => (string) ($cfg('bascula_etiquetas_tipo', 'precio') ?: 'precio'),
                'nombre_negocio' => (string) ($cfg('nombre_negocio', 'Minimarket') ?: 'Minimarket'),
            ],
            'turnoAbierto' => $turno ? ['id' => $turno->id, 'fondo_inicial' => (float) $turno->fondo_inicial] : null,
            'departamentos' => Departamento::orderBy('nombre')->get(['id', 'nombre']),
            'categoriasGasto' => \App\Models\GastoCategoria::orderBy('nombre')->get(['id', 'nombre']),
        ];
    }
}
