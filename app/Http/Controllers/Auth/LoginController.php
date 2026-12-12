<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if ($request->user()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credenciales = $request->validate([
            'usuario' => ['required', 'string'],
            'contrasena' => ['required', 'string'],
        ]);

        $clave = 'login:' . strtolower($credenciales['usuario']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return back()->withErrors([
                'usuario' => 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.',
            ])->onlyInput('usuario');
        }

        $usuario = User::query()
            ->where('usuario', $credenciales['usuario'])
            ->where('activo', true)
            ->first();

        if (! $usuario || ! Hash::check($credenciales['contrasena'], (string) $usuario->password_hash)) {
            RateLimiter::hit($clave, 60);

            return back()->withErrors([
                'usuario' => 'Usuario o contraseña incorrectos.',
            ])->onlyInput('usuario');
        }

        RateLimiter::clear($clave);
        Auth::login($usuario, false);
        $request->session()->regenerate();
        $request->session()->put('sucursal_id', $usuario->sucursal_id ?: null);

        $soloPesaje = $usuario->tienePermiso('pesaje') && ! $usuario->esAdmin()
            && ! array_diff($usuario->permisos, ['pesaje', 'pesaje_anular', 'pesaje_reimprimir']);

        return redirect()->intended(route($soloPesaje ? 'pesaje.index' : 'dashboard'))
            ->with('success', 'Bienvenido, ' . $usuario->nombre);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
