<?php

namespace App\Http\Controllers;

use App\Models\GastoCategoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GastoCategoriaController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', 'unique:gastos_categorias,nombre'],
        ]);
        GastoCategoria::create($datos);

        return back()->with('success', 'Categoría de gasto creada.');
    }

    public function update(Request $request, GastoCategoria $categoria): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', Rule::unique('gastos_categorias', 'nombre')->ignore($categoria->id)],
        ]);
        $categoria->update($datos);

        return back()->with('success', 'Categoría actualizada.');
    }

    public function destroy(GastoCategoria $categoria): RedirectResponse
    {
        $categoria->delete();

        return back()->with('success', 'Categoría eliminada.');
    }
}
