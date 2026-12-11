<?php

namespace App\Http\Controllers;

use App\Models\Sucursal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SucursalActualController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'sucursal_id' => ['required', 'integer', 'exists:sucursales,id'],
        ]);

        $usuario = $request->user();
        $destino = (int) $datos['sucursal_id'];

        $sucursal = Sucursal::findOrFail($destino);
        if (! $sucursal->activa) {
            return back()->with('error', 'Esa sucursal está inactiva.');
        }

        $permitido = $usuario->esAdmin() || empty($usuario->sucursal_id);
        if (! $permitido) {
            abort(403, 'No puedes cambiar de sucursal con tu perfil.');
        }

        $request->session()->put('sucursal_id', $destino);

        return back()->with('success', 'Sucursal activa: ' . $sucursal->nombre);
    }
}
