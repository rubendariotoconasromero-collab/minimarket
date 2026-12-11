<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\QrPago;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PagosQrConfigController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function update(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'qr_tipo_preferido' => ['nullable', 'in:dinamico,estatico'],
            'qr_username' => ['nullable', 'string', 'max:120'],
            'qr_password' => ['nullable', 'string', 'max:255'],
            'qr_cuenta' => ['nullable', 'string', 'max:80'],
            'qr_apikey' => ['nullable', 'string', 'max:255'],
            'qr_moneda' => ['nullable', 'in:BOB,USD'],
            'qr_branch_code' => ['nullable', 'string', 'max:40'],
        ]);

        $valores = $datos;
        foreach (['qr_habilitado', 'qr_voz_alerta', 'qr_bip_alerta', 'qr_simulado'] as $flag) {
            $valores[$flag] = $request->boolean($flag) ? '1' : '0';
        }
        $valores['qr_tipo_preferido'] = $datos['qr_tipo_preferido'] ?? 'dinamico';

        $this->configuracion->setMany($valores);

        return back()->with('success', 'Configuración QR guardada.');
    }

    public function generarEstatico(): RedirectResponse
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $cta = (string) ($this->configuracion->get('qr_cuenta', '', $sucursalId) ?: 'CUENTA-DEMO');
        $moneda = (string) $this->configuracion->get('qr_moneda', 'BOB', $sucursalId);
        $qrId = 'QRS-' . strtoupper(bin2hex(random_bytes(5)));

        $this->configuracion->setMany([
            'qr_estatico_payload' => 'MINIMARKET-ESTATICO|' . $cta . '|' . $moneda,
            'qr_estatico_vigencia' => now()->addYear()->toDateString(),
            'qr_estatico_id' => $qrId,
        ], $sucursalId);

        QrPago::create([
            'qr_id' => $qrId,
            'sucursal_id' => $sucursalId,
            'monto' => 0,
            'tipo' => 'estatico',
            'estado' => 'pendiente',
        ]);

        return back()->with('success', 'QR estático generado (vigencia 1 año).');
    }
}
