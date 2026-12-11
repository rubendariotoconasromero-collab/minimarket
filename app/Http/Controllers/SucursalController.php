<?php

namespace App\Http\Controllers;

use App\Domain\Configuracion\ConfiguracionService;
use App\Models\Producto;
use App\Models\Sucursal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SucursalController extends Controller
{
    public function __construct(private readonly ConfiguracionService $configuracion) {}

    public function index(): Response
    {
        return Inertia::render('Sucursales/Index', [
            'sucursales' => Sucursal::query()->orderBy('nombre')->get(['id', 'nombre', 'direccion', 'telefono', 'activa']),
            'sucursalActualId' => $this->configuracion->sucursalActualId(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
        ]);

        $actualId = $this->configuracion->sucursalActualId();

        DB::transaction(function () use ($datos, $actualId) {
            $nueva = Sucursal::create($datos + ['activa' => true]);

            // Copiar la configuración de la sucursal actual.
            $configAct = DB::table('configuraciones')->where('sucursal_id', $actualId)->get();
            if ($configAct->isNotEmpty()) {
                DB::table('configuraciones')->insert(
                    $configAct->map(fn ($fila) => [
                        'sucursal_id' => $nueva->id,
                        'clave' => $fila->clave,
                        'valor' => $fila->valor,
                    ])->all()
                );
            }

            if ($this->configuracion->get('sincronizar_productos_nuevas_sucursales', '1', $actualId) === '1') {
                $productoIds = Producto::query()->where('activo', true)->pluck('id');
                $filas = $productoIds->map(fn ($pid) => [
                    'producto_id' => $pid,
                    'sucursal_id' => $nueva->id,
                    'stock' => 0,
                ])->all();
                if ($filas) {
                    DB::table('producto_sucursal')->insertOrIgnore($filas);
                }
            }
        });

        return redirect()->route('sucursales.index')->with('success', 'Sucursal creada.');
    }

    public function update(Request $request, Sucursal $sucursal): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
        ]);

        $sucursal->update($datos);

        return back()->with('success', 'Sucursal actualizada.');
    }

    public function toggle(Sucursal $sucursal): RedirectResponse
    {
        if ((int) $sucursal->id === $this->configuracion->sucursalActualId()) {
            return back()->with('error', 'No puedes desactivar la sucursal activa.');
        }

        $sucursal->update(['activa' => ! $sucursal->activa]);

        return back()->with('success', 'Estado de la sucursal actualizado.');
    }
}
