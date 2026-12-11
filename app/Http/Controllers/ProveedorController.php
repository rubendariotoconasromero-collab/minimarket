<?php

namespace App\Http\Controllers;

use App\Models\Proveedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProveedorController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'rfc' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:160'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'disponible_global' => ['nullable', 'boolean'],
        ]);
        $datos['disponible_global'] = $request->boolean('disponible_global', true);
        Proveedor::create($datos);

        return back()->with('success', 'Proveedor creado.');
    }

    public function update(Request $request, Proveedor $proveedor): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:160'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'rfc' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:160'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'disponible_global' => ['nullable', 'boolean'],
        ]);
        $datos['disponible_global'] = $request->boolean('disponible_global');
        $proveedor->update($datos);

        return back()->with('success', 'Proveedor actualizado.');
    }

    public function destroy(Proveedor $proveedor): RedirectResponse
    {
        $proveedor->update(['activo' => false]);

        return back()->with('success', 'Proveedor desactivado.');
    }
}
