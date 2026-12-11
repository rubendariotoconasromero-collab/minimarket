<?php

namespace App\Http\Controllers;

use App\Domain\Caja\CajaService;
use App\Domain\Configuracion\ConfiguracionService;
use App\Models\CajaTurno;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CierreCajaController extends Controller
{
    public function __construct(
        private readonly CajaService $caja,
        private readonly ConfiguracionService $configuracion,
    ) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $tab = $request->query('tab', 'realizar');
        $turno = $this->caja->turnoAbierto($sucursalId, $request->user()->id);

        $usuarioFiltro = (int) $request->query('usuario_id', 0);
        $desde = (string) $request->query('desde', now()->subDays(30)->toDateString());
        $hasta = (string) $request->query('hasta', now()->toDateString());

        $historialQuery = CajaTurno::query()
            ->from('caja_turnos as ct')
            ->join('usuarios as u', 'u.id', '=', 'ct.usuario_id')
            ->select('ct.*', 'u.nombre as usuario')
            ->where('ct.sucursal_id', $sucursalId)
            ->where('ct.estado', 'cerrada')
            ->whereDate('ct.fecha_cierre', '>=', $desde)
            ->whereDate('ct.fecha_cierre', '<=', $hasta);

        if ($usuarioFiltro > 0) {
            $historialQuery->where('ct.usuario_id', $usuarioFiltro);
        }
        $historial = $historialQuery->orderByDesc('ct.id')->limit(100)->get();
        foreach ($historial as $t) {
            $t->resumen_calculado = $this->caja->resumen($t);
        }

        $turnoPrint = null;
        $resumenPrint = null;
        if ($cierreId = (int) $request->query('cierre', 0)) {
            $turnoPrint = CajaTurno::find($cierreId);
            if ($turnoPrint) {
                $resumenPrint = $this->caja->resumen($turnoPrint);
            }
        }

        return Inertia::render('Cierre/Index', [
            'tab' => $tab,
            'turno' => $turno,
            'resumen' => $turno ? $this->caja->resumen($turno) : null,
            'fondoConfigurado' => (float) ($this->configuracion->get('fondo_inicial_caja', '250', $sucursalId) ?: 250),
            'historial' => $historial,
            'filtros' => [
                'usuario_id' => $usuarioFiltro,
                'desde' => $desde,
                'hasta' => $hasta,
            ],
            'usuarios' => User::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'turnoPrint' => $turnoPrint,
            'resumenPrint' => $resumenPrint,
            'nombreNegocio' => $this->configuracion->get('nombre_negocio', 'Minimarket', $sucursalId),
        ]);
    }

    public function abrir(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'fondo_inicial' => ['nullable', 'numeric', 'min:0'],
        ]);

        $turno = $this->caja->abrir(
            $this->configuracion->sucursalActualId(),
            $request->user()->id,
            isset($datos['fondo_inicial']) ? (float) $datos['fondo_inicial'] : null,
        );

        return back()->with('success', 'Caja abierta con fondo inicial de Bs ' . number_format((float) $turno->fondo_inicial, 2) . '.');
    }

    public function cerrar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'efectivo_real' => ['required', 'numeric', 'min:0'],
        ]);

        $turno = $this->caja->turnoAbierto($this->configuracion->sucursalActualId(), $request->user()->id);
        if (! $turno) {
            return back()->with('error', 'No hay caja abierta para cerrar.');
        }

        try {
            $resultado = $this->caja->cerrar($turno, (float) $datos['efectivo_real']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('cierre.index', ['tab' => 'historial', 'cierre' => $turno->id])
            ->with('success', 'Cierre registrado. Diferencia: Bs ' . number_format($resultado['diferencia'], 2) . '.');
    }
}
