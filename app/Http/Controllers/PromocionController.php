<?php

namespace App\Http\Controllers;

use App\Models\Promocion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PromocionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'producto_id' => ['required', 'exists:productos,id'],
            'tipo' => ['required', 'in:porcentaje,monto'],
            'valor' => ['required', 'numeric', 'gt:0'],
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'activa' => ['nullable', 'boolean'],
        ]);
        $datos['activa'] = $request->boolean('activa', true);
        Promocion::create($datos);

        return back()->with('success', 'Promoción guardada.');
    }

    public function destroy(Promocion $promocion): RedirectResponse
    {
        $promocion->delete();

        return back()->with('success', 'Promoción eliminada.');
    }
}
