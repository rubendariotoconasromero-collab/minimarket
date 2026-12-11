<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClienteController extends Controller
{
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $limit = $this->porPagina($request);

        $query = Cliente::query();
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('nombre', 'like', "%{$q}%")
                ->orWhere('telefono', 'like', "%{$q}%")
                ->orWhere('rfc', 'like', "%{$q}%"));
        }

        return Inertia::render('Clientes/Index', [
            'clientes' => $query->orderBy('nombre')->paginate($limit)->withQueryString(),
            'filtros' => ['q' => $q, 'limit' => $limit],
            'total' => Cliente::where('activo', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:180'],
            'rfc' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:160'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'limite_credito' => ['nullable', 'numeric', 'min:0'],
            'puntos' => ['nullable', 'integer', 'min:0'],
        ]);
        $datos['limite_credito'] = (float) ($datos['limite_credito'] ?? 0);
        $datos['puntos'] = (int) ($datos['puntos'] ?? 0);
        $datos['activo'] = true;
        Cliente::create($datos);

        return back()->with('success', 'Cliente guardado.');
    }

    public function update(Request $request, Cliente $cliente): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:180'],
            'rfc' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:160'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'limite_credito' => ['nullable', 'numeric', 'min:0'],
            'puntos' => ['nullable', 'integer', 'min:0'],
        ]);
        $cliente->update($datos);

        return back()->with('success', 'Cliente actualizado.');
    }

    public function destroy(Cliente $cliente): RedirectResponse
    {
        $cliente->update(['activo' => false]);

        return back()->with('success', 'Cliente desactivado.');
    }

    private function porPagina(Request $request): int
    {
        $l = (int) $request->query('limit', 10);

        return in_array($l, [10, 25, 50, 100], true) ? $l : 10;
    }
}
