<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $cajeroSinPermisos;

    private User $cajeroVentas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nombre' => 'Admin Test',
            'usuario' => 'admin_t',
            'password_hash' => Hash::make('x'),
            'rol' => 'admin',
            'permisos' => null,
            'activo' => true,
        ]);
        $this->cajeroSinPermisos = User::create([
            'nombre' => 'Cajero Sin',
            'usuario' => 'cajero_t0',
            'password_hash' => Hash::make('x'),
            'rol' => 'cajero',
            'permisos' => [],
            'activo' => true,
        ]);
        $this->cajeroVentas = User::create([
            'nombre' => 'Cajero Ventas',
            'usuario' => 'cajero_t1',
            'password_hash' => Hash::make('x'),
            'rol' => 'cajero',
            'permisos' => ['ventas'],
            'activo' => true,
        ]);

        Route::get('/__test/ventas', fn () => response('ok'))
            ->middleware(['web', 'auth', 'permiso:ventas']);
    }

    public function test_admin_tiene_todos_los_permisos(): void
    {
        foreach (Permissions::claves() as $clave) {
            $this->assertTrue($this->admin->tienePermiso($clave), "Falta permiso {$clave} para admin");
            $this->assertTrue($this->admin->can('modulo.' . $clave), "Gate modulo.{$clave} denegado a admin");
        }
    }

    public function test_cajero_respeta_sus_permisos_json(): void
    {
        $this->assertTrue($this->cajeroVentas->tienePermiso('ventas'));
        $this->assertFalse($this->cajeroVentas->tienePermiso('productos'));
        $this->assertFalse($this->cajeroVentas->tienePermiso('configuracion'));
        $this->assertFalse($this->cajeroSinPermisos->tienePermiso('ventas'));
    }

    public function test_middleware_permiso_bloquea_y_permite(): void
    {
        $this->actingAs($this->cajeroSinPermisos)
            ->get('/__test/ventas')
            ->assertForbidden();

        $this->actingAs($this->cajeroVentas)
            ->get('/__test/ventas')
            ->assertOk()
            ->assertSee('ok');

        $this->actingAs($this->admin)
            ->get('/__test/ventas')
            ->assertOk();
    }
}
