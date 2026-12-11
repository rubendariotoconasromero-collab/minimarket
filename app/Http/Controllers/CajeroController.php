<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class CajeroController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request, null);
        User::create($datos);

        return back()->with('success', 'Usuario creado.');
    }

    public function update(Request $request, User $usuario): RedirectResponse
    {
        $datos = $this->validar($request, $usuario, actualizar: true);
        $usuario->update($datos);

        return back()->with('success', 'Usuario actualizado.');
    }

    public function destroy(Request $request, User $usuario): RedirectResponse
    {
        if ((int) $usuario->id === (int) $request->user()->id) {
            return back()->with('error', 'No puedes desactivar tu propio usuario.');
        }

        $usuario->update(['activo' => false]);

        return back()->with('success', 'Usuario desactivado.');
    }

    private function validar(Request $request, ?User $usuario, bool $actualizar = false): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'usuario' => ['required', 'string', 'max:80', Rule::unique('usuarios', 'usuario')->ignore($usuario?->id)],
            'password' => [$actualizar ? 'nullable' : 'required', 'string', 'min:4', 'max:255'],
            'rol' => ['required', 'in:admin,cajero'],
            'sucursal_id' => ['nullable', 'integer', 'exists:sucursales,id'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['string', Rule::in(Permissions::claves())],
        ]);

        $rol = $datos['rol'];
        $salida = [
            'nombre' => $datos['nombre'],
            'usuario' => $datos['usuario'],
            'rol' => $rol,
            'sucursal_id' => $rol === 'admin' ? ($datos['sucursal_id'] ?? null) : ($datos['sucursal_id'] ?? null),
            'permisos' => $rol === 'admin' ? null : array_values((array) ($datos['permisos'] ?? [])),
            'activo' => true,
        ];

        if (! empty($datos['password'] ?? null)) {
            $salida['password_hash'] = Hash::make($datos['password']);
        }

        return $salida;
    }
}
