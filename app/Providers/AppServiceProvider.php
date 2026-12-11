<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Un Gate por módulo: `modulo.ventas`, `modulo.productos`, …
        foreach (Permissions::claves() as $clave) {
            Gate::define('modulo.' . $clave, fn (User $user) => $user->tienePermiso($clave));
        }
    }
}
