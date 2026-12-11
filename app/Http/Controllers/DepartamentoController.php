<?php

namespace App\Http\Controllers;

use App\Models\Departamento;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepartamentoController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', 'unique:departamentos,nombre'],
        ]);
        Departamento::create($datos);

        return back()->with('success', 'Departamento creado.');
    }

    public function update(Request $request, Departamento $departamento): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120', Rule::unique('departamentos', 'nombre')->ignore($departamento->id)],
        ]);
        $departamento->update($datos);

        return back()->with('success', 'Departamento actualizado.');
    }

    public function destroy(Departamento $departamento): RedirectResponse
    {
        try {
            $departamento->delete();
        } catch (QueryException) {
            return back()->with('error', 'No se puede eliminar: tiene productos asignados.');
        }

        return back()->with('success', 'Departamento eliminado.');
    }
}
