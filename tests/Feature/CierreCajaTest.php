<?php

namespace Tests\Feature;

use App\Domain\Caja\CajaService;
use App\Models\CajaTurno;
use App\Models\Configuracion;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CierreCajaTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sucursal = Sucursal::create(['nombre' => 'Cierre Test ' . Str::random(5), 'activa' => true]);
        Configuracion::create([
            'sucursal_id' => $this->sucursal->id,
            'clave' => 'fondo_inicial_caja',
            'valor' => '100',
        ]);

        $this->admin = User::create([
            'nombre' => 'Admin Cierre', 'usuario' => 'admin_cierre_' . Str::random(4),
            'password_hash' => Hash::make('x'), 'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);

        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);
    }

    private function abrirTurno(): CajaTurno
    {
        return app(CajaService::class)->abrir($this->sucursal->id, $this->admin->id, 100);
    }

    public function test_cerrar_caja_web_con_efectivo_real_valido(): void
    {
        $turno = $this->abrirTurno();

        $this->post('/cierre-caja/cerrar', ['efectivo_real' => 100])
            ->assertRedirect(route('cierre.index', ['tab' => 'historial', 'cierre' => $turno->id]));

        $turno->refresh();
        $this->assertSame('cerrada', $turno->estado);
        $this->assertEqualsWithDelta(100.0, (float) $turno->efectivo_real, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $turno->diferencia, 0.001);
    }

    public function test_cerrar_caja_web_sin_efectivo_real_falla_validacion(): void
    {
        $turno = $this->abrirTurno();

        $this->from('/cierre-caja')
            ->post('/cierre-caja/cerrar', [])
            ->assertSessionHasErrors('efectivo_real')
            ->assertRedirect('/cierre-caja');

        $this->assertSame('abierta', $turno->fresh()->estado);
    }
}
