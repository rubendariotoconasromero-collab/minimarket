<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Gasto;
use App\Models\GastoCategoria;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GastoController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function index(Request $request): Response
    {
        $sucursalId = $this->configuracion->sucursalActualId();
        $usuarioFiltro = (int) $request->query('usuario_id', 0);
        $desde = (string) $request->query('desde', now()->startOfMonth()->toDateString());
        $hasta = (string) $request->query('hasta', now()->toDateString());
        $porPagina = $this->porPagina($request);

        $query = Gasto::query()
            ->from('gastos as g')
            ->join('usuarios as u', 'u.id', '=', 'g.usuario_id')
            ->leftJoin('gastos_categorias as gc', 'gc.id', '=', 'g.categoria_id')
            ->select('g.*', 'u.nombre as usuario', 'gc.nombre as categoria')
            ->where('g.sucursal_id', $sucursalId)
            ->whereDate('g.created_at', '>=', $desde)
            ->whereDate('g.created_at', '<=', $hasta);

        if ($usuarioFiltro > 0) {
            $query->where('g.usuario_id', $usuarioFiltro);
        }

        $totalPeriodo = (float) (clone $query)->sum('g.monto');
        $gastos = $query->orderByDesc('g.id')->paginate($porPagina)->withQueryString();

        return Inertia::render('Gastos/Index', [
            'gastos' => $gastos,
            'totalPeriodo' => $totalPeriodo,
            'categorias' => GastoCategoria::orderBy('nombre')->get(['id', 'nombre']),
            'usuarios' => User::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'filtros' => [
                'usuario_id' => $usuarioFiltro,
                'desde' => $desde,
                'hasta' => $hasta,
                'limit' => $porPagina,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'categoria_id' => ['nullable', 'integer', 'exists:gastos_categorias,id'],
            'concepto' => ['required', 'string', 'max:255'],
            'monto' => ['required', 'numeric', 'gt:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'afecta_caja' => ['nullable', 'boolean'],
        ]);

        Gasto::create([
            'sucursal_id' => $this->configuracion->sucursalActualId(),
            'usuario_id' => $request->user()->id,
            'categoria_id' => $datos['categoria_id'] ?? null,
            'concepto' => $datos['concepto'],
            'monto' => (float) $datos['monto'],
            'notas' => $datos['notas'] ?? '',
            'afecta_caja' => $request->boolean('afecta_caja', false),
        ]);

        return back()->with('success', 'Gasto registrado: Bs ' . number_format((float) $datos['monto'], 2));
    }

    public function destroy(Gasto $gasto): RedirectResponse
    {
        $gasto->delete();

        return back()->with('success', 'Gasto eliminado.');
    }

    private function porPagina(Request $request): int
    {
        $l = (int) $request->query('limit', 10);

        return in_array($l, [10, 25, 50, 100], true) ? $l : 10;
    }
}
